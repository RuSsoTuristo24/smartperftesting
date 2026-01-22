<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Web\HttpClient;
use SmartPerfTesting\Internal\Access\AccessChecker;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\AuthCodeTable;
use SmartPerfTesting\Internal\Model\ExternalUserTable;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Exception\AuthException;
use SmartPerfTesting\Internal\Service\Logger;

Loc::loadMessages(__FILE__);

class AuthService
{
    private const AUTH_CODE_EXPIRATION_MINUTES = 5;
    private const IDENTIFICATION_TOKEN_EXPIRATION_MINUTES = 5;
    private const TOKEN_TYPE_AUTH_CODE = 'AUTH_CODE';
    private const TOKEN_TYPE_IDENTIFICATION = 'IDENTIFICATION_TOKEN';

    /**
     * Генерирует одноразовый токен для безопасной идентификации после проверки 2FA кода.
     *
     * @param int $externalId ID пользователя.
     * @return string Сгенерированный токен.
     * @throws AuthException В случае ошибки создания токена.
     */
    public function generateIdentificationToken(int $externalId): string
    {
        $token = bin2hex(random_bytes(32)); // 64-символьный токен
        $dateCreate = new DateTime();
        $dateExpire = (new DateTime())->add('+' . self::IDENTIFICATION_TOKEN_EXPIRATION_MINUTES . ' minutes');

        $addResult = AuthCodeTable::add([
            'EXTERNAL_ID' => $externalId,
            'CODE' => $token,
            'DATE_CREATE' => $dateCreate,
            'DATE_EXPIRE' => $dateExpire,
            'IS_USED' => 'N',
            'TYPE' => self::TOKEN_TYPE_IDENTIFICATION,
        ]);

        if (!$addResult->isSuccess())
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_GENERATE_TOKEN'));
        }

        Logger::log('identification_token_generated', [
            'external_id' => $externalId,
            'token_length' => strlen($token),
            'expires_in_minutes' => self::IDENTIFICATION_TOKEN_EXPIRATION_MINUTES,
        ], '/upload/smartperftesting/auth_flow.log');

        return $token;
    }

    /**
     * Проверяет токен идентификации и возвращает external_id пользователя.
     * Использует атомарную операцию для защиты от Race Condition.
     *
     * @param string $token Токен идентификации.
     * @return int|null ID пользователя или null если токен невалиден.
     */
    private function validateIdentificationToken(string $token): ?int
    {
        if (empty($token) || strlen($token) !== 64)
        {
            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('identification_token_invalid_format', [
                'token_length' => strlen($token),
            ], '/upload/smartperftesting/security.log');

            return null;
        }

        // Получаем запись для проверки
        $record = AuthCodeTable::getList([
            'filter' => [
                'CODE' => $token,
                'IS_USED' => 'N',
                'TYPE' => self::TOKEN_TYPE_IDENTIFICATION,
                '>=DATE_EXPIRE' => new DateTime(),
            ],
            'limit' => 1
        ])->fetch();

        if (!$record)
        {
            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('identification_token_not_found', [
                'token_prefix' => substr($token, 0, 8) . '...',
            ], '/upload/smartperftesting/security.log');

            return null;
        }

        // АТОМАРНАЯ ОПЕРАЦИЯ: Помечаем токен использованным с проверкой IS_USED='N'
        // Это защищает от Race Condition - если два запроса попытаются использовать
        // один токен одновременно, только один из них успешно обновит запись
        $connection = Application::getConnection();
        $sqlHelper = $connection->getSqlHelper();

        $affectedRows = $connection->queryExecute(
            "UPDATE " . AuthCodeTable::getTableName() . "
             SET IS_USED = 'Y'
             WHERE ID = " . (int)$record['ID'] . " AND IS_USED = 'N'"
        );

        // Получаем количество затронутых строк
        $rowsAffected = $connection->getAffectedRowsCount();

        if ($rowsAffected === 0)
        {
            // Токен уже был использован другим процессом (Race Condition)
            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('identification_token_race_condition', [
                'token_prefix' => substr($token, 0, 8) . '...',
                'record_id' => $record['ID'],
            ], '/upload/smartperftesting/security.log');

            return null;
        }

        // TODO: Логирование для отладки, можно удалить в продакшене
        Logger::log('identification_token_validated', [
            'external_id' => $record['EXTERNAL_ID'],
            'token_age_seconds' => time() - $record['DATE_CREATE']->getTimestamp(),
        ], '/upload/smartperftesting/auth_flow.log');

        return (int)$record['EXTERNAL_ID'];
    }

    /**
     * Генерирует и отправляет код авторизации пользователю.
     *
     * @param int $externalId ID пользователя в Bitrix24.
     * @return array Результат операции (успех).
     * @throws AuthException В случае ошибок валидации или отправки кода.
     * @throws \Bitrix\Main\ArgumentNullException
     * @throws \Bitrix\Main\ArgumentOutOfRangeException
     * @throws \Exception
     */
    public function generateAndSendAuthCode(int $externalId): array
    {
        if ($externalId <= 0) 
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_ID'));
        }

        $code = strval(random_int(100000, 999999)); // 6-значный код
        $dateCreate = new DateTime();
        $dateExpire = (new DateTime())->add('+' . self::AUTH_CODE_EXPIRATION_MINUTES . ' minutes');

        $addResult = AuthCodeTable::add([
            'EXTERNAL_ID' => $externalId,
            'CODE' => $code,
            'DATE_CREATE' => $dateCreate,
            'DATE_EXPIRE' => $dateExpire,
            'IS_USED' => 'N',
            'TYPE' => self::TOKEN_TYPE_AUTH_CODE,
        ]);

        if (!$addResult->isSuccess()) 
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_GENERATE_CODE'));
        }

        $webhookUrl = Option::get('smartperftesting', 'webhook_message_send_url', '');
        if (empty($webhookUrl)) 
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_URL_NOT_CONFIGURED'));
        }

        $botId = Option::get('smartperftesting', 'bot_id', '1'); // Получаем BOT_ID из настроек модуля, по умолчанию 1
        $clientId = Option::get('smartperftesting', 'client_id', 'smartperftesting_bot'); // Получаем CLIENT_ID из настроек модуля, по умолчанию smartperftesting_bot

        $messageText = Loc::getMessage('SMART_PERF_TESTING_AUTH_CODE_MESSAGE', ['#CODE#' => $code]);
        $message = urlencode($messageText);

        $fullUrl = $webhookUrl;
        $fullUrl .= (strpos($fullUrl, '?') === false ? '?' : '&') . 'BOT_ID=' . $botId;
        $fullUrl .= '&DIALOG_ID=' . $externalId;
        $fullUrl .= '&MESSAGE=' . $message;
        $fullUrl .= '&CLIENT_ID=' . $clientId;

        try
        {
            $httpClient = new HttpClient();
            $response = $httpClient->get($fullUrl);
            $responseData = json_decode($response, true);

            // Логируем отправку вебхука через общий логгер
            Logger::log('generateAndSendAuthCode', [
                'externalId' => $externalId,
                'code' => $code,
                'fullUrl' => $fullUrl,
                'rawResponse' => $response,
                'decodedResponse' => $responseData,
            ]);

            if (!isset($responseData['result']) || (int)$responseData['result'] <= 0) // Изменяем условие проверки
            {
                $errorCode = isset($responseData['error']) ? (string)$responseData['error'] : '';
                $errorMessage = Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_SENDING_CODE');

                if ($errorCode === 'CHAT_ID')
                {
                    $errorMessage = Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_CHAT_NOT_FOUND') ?: $errorMessage;
                }

                // Дополнительный лог финального сообщения
                Logger::log('generateAndSendAuthCode_error', [
                    'externalId' => $externalId,
                    'errorCode' => $errorCode,
                    'finalErrorMessage' => $errorMessage,
                ]);

                // Технический лог ошибки вебхука в отдельный файл
                Logger::log('webhook_send_error', [
                    'externalId' => $externalId,
                    'fullUrl' => $fullUrl,
                    'rawResponse' => $response,
                    'decodedResponse' => $responseData,
                ], '/upload/smartperftesting/webhook_error.log');

                throw new AuthException($errorMessage);
            }
        } 
        catch (AuthException $e) 
        {
            // Не перетираем сообщение, просто пробрасываем дальше, но технически логируем
            Logger::log('webhook_send_authexception', [
                'externalId' => $externalId,
                'message' => $e->getMessage(),
            ], '/upload/smartperftesting/webhook_error.log');

            throw $e;
        } 
        catch (\Exception $e) 
        {
            Logger::log('webhook_send_exception', [
                'externalId' => $externalId,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], '/upload/smartperftesting/webhook_error.log');

            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_CALL'), 0, $e);
        }

        return ['status' => 'success', 'message' => Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_CODE_SENT')];
    }

    /**
     * Проверяет код авторизации.
     *
     * @param int $externalId ID пользователя в Bitrix24.
     * @param string $code Код авторизации.
     * @param int|null $testId ID теста (для поиска активных попыток).
     * @return array Результат операции (успех).
     * @throws AuthException В случае ошибок валидации или неверного кода.
     */
    public function checkAuthCode(int $externalId, string $code, ?int $testId = null): array
    {
        if ($externalId <= 0 || empty($code)) 
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_ID_OR_CODE'));
        }

        $authCode = AuthCodeTable::getList([
            'filter' => [
                'EXTERNAL_ID' => $externalId,
                'CODE' => $code,
                'IS_USED' => 'N',
                'TYPE' => self::TOKEN_TYPE_AUTH_CODE,
                '>=DATE_EXPIRE' => new DateTime(),
            ],
            'order' => ['DATE_CREATE' => 'DESC'],
            'limit' => 1
        ])->fetch();

        if (!$authCode)
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_OR_EXPIRED_CODE'));
        }

        // АТОМАРНАЯ ОПЕРАЦИЯ: Помечаем код использованным с проверкой IS_USED='N'
        // Защита от Race Condition - только один запрос может использовать код
        $connection = Application::getConnection();
        $connection->queryExecute(
            "UPDATE " . AuthCodeTable::getTableName() . "
             SET IS_USED = 'Y'
             WHERE ID = " . (int)$authCode['ID'] . " AND IS_USED = 'N'"
        );

        $rowsAffected = $connection->getAffectedRowsCount();

        if ($rowsAffected === 0)
        {
            // Код уже был использован другим процессом
            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('auth_code_race_condition', [
                'external_id' => $externalId,
                'auth_code_id' => $authCode['ID'],
            ], '/upload/smartperftesting/security.log');

            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_OR_EXPIRED_CODE'));
        }

        $userDataFromWebhook = $this->fetchUserDataFromWebhookCorrected($externalId); // Используем новый метод

        $externalUserRecordId = 0;
        $manualInputRequired = false;
        $userDataToReturn = null;

        $existingExternalUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
        ])->fetch();

        if ($existingExternalUser) 
        {
            $externalUserRecordId = $existingExternalUser['ID'];
            if ($userDataFromWebhook) {
                ExternalUserTable::update($existingExternalUser['ID'], [
                    'NAME' => $userDataFromWebhook['NAME'],
                    'LAST_NAME' => $userDataFromWebhook['LAST_NAME'],
                    'EMAIL' => $userDataFromWebhook['EMAIL'],
                    'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? '',
                    'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? '',
                    'DATE_UPDATE' => new DateTime(),
                ]);
            }
        } 
        else 
        {
            // If user doesn't exist in ExternalUserTable, create a new entry
            $fieldsToCreate = [
                'EXTERNAL_ID' => $externalId,
                'NAME' => $userDataFromWebhook['NAME'] ?? '',
                'LAST_NAME' => $userDataFromWebhook['LAST_NAME'] ?? '',
                'EMAIL' => $userDataFromWebhook['EMAIL'] ?? '',
                'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? '',
                'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? '',
                'DATE_CREATE' => new DateTime(),
            ];
            $addResult = ExternalUserTable::add($fieldsToCreate);
            if (!$addResult->isSuccess()) {
                throw new AuthException(implode(', ', $addResult->getErrorMessages()));
            }
            $externalUserRecordId = $addResult->getId();
        }

        // Получаем полные данные пользователя из ExternalUserTable после всех операций
        if ($externalUserRecordId > 0) 
        {
            $updatedUser = ExternalUserTable::query()
                ->where('ID', $externalUserRecordId)
                ->fetch();
            if ($updatedUser) {
                $userDataToReturn = [
                    'id' => $updatedUser['ID'],
                    'external_id' => $updatedUser['EXTERNAL_ID'],
                    'name' => $updatedUser['NAME'],
                    'last_name' => $updatedUser['LAST_NAME'],
                    'email' => $updatedUser['EMAIL'],
                    'work_position' => $updatedUser['WORK_POSITION'] ?? '',
                    'work_department' => $updatedUser['WORK_DEPARTMENT'] ?? '',
                ];
                // Check if essential fields are still empty, requiring manual input
                if (empty($updatedUser['NAME']) || empty($updatedUser['LAST_NAME'])) {
                    $manualInputRequired = true;
                }
            } 
            else 
            {
                $manualInputRequired = true;
                $userDataToReturn = null;
            }
        } 
        else 
        {
            $manualInputRequired = true;
            $userDataToReturn = null;
        }

        $activeAttemptId = $this->getActiveAttemptId($testId, $externalUserRecordId);

        // ✅ НОВОЕ: Генерируем токен идентификации вместо прямой установки сессии
        $identificationToken = $this->generateIdentificationToken($externalId);

        return [
            'status' => 'success',
            'identification_token' => $identificationToken,  // Токен для завершения идентификации
            'user' => $userDataToReturn,
            'active_attempt_id' => $activeAttemptId,
            'manual_input_required' => $manualInputRequired,
            'external_id_for_manual_input' => $externalId,
        ];
    }

    /**
     * Создает или связывает пользователя Bitrix с внешним пользователем.
     * Авторизует пользователя в системе Bitrix через CUser.
     *
     * @param int $externalId EXTERNAL_ID пользователя (ID в Bitrix24).
     * @param array $userData Данные пользователя (NAME, LAST_NAME, EMAIL и т.д.).
     * @return bool true в случае успеха, false в случае ошибки.
     * @throws AuthException В случае ошибок создания/связывания пользователя.
     */
    public function loginUser(int $externalId, array $userData = []): bool
    {
        global $USER;
        
        if ($externalId <= 0)
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_ID'));
        }
        
        // 1. Ищем запись в ExternalUserTable по EXTERNAL_ID
        $extUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
            'limit' => 1
        ])->fetch();
        
        $bitrixUserId = null;
        
        // 2. Проверяем, авторизован ли текущий посетитель на портале
        if (is_object($USER) && $USER->IsAuthorized())
        {
            $bitrixUserId = (int)$USER->GetID();
            
            // Получаем только XML_ID пользователя через ORM (оптимизация - не все поля)
            // Используем явный оператор =ID для поиска по первичному ключу
            $userDataFromDB = \Bitrix\Main\UserTable::getList([
                'filter' => ['ID' => $bitrixUserId],
                'select' => ['XML_ID'],
                'limit' => 1,
            ])->fetch();
            
            $xmlId = 'EXT_' . $externalId;
            $groupId = (int)Option::get('smartperftesting', 'external_users_group_id', 0);
            
            $needsUpdate = false;
            $updateFields = [];
            
            // Проверяем XML_ID - если пустой, заполняем
            if (empty($userDataFromDB['XML_ID']))
            {
                $updateFields['XML_ID'] = $xmlId;
                $needsUpdate = true;
                
                Logger::log('loginUser_fill_xml_id', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'xml_id' => $xmlId,
                ], '/upload/smartperftesting/auth_flow.log');
            }
            
            // Обновляем пользователя, если нужно (XML_ID)
            if ($needsUpdate)
            {
                $userObj = new \CUser();
                if (!$userObj->Update($bitrixUserId, $updateFields))
                {
                    Logger::log('loginUser_update_user_error', [
                        'external_id' => $externalId,
                        'bitrix_user_id' => $bitrixUserId,
                        'error' => $userObj->LAST_ERROR,
                        'update_fields' => $updateFields,
                    ], '/upload/smartperftesting/auth_flow.log');
                    
                    // Не прерываем выполнение, только логируем ошибку
                }
                else
                {
                    Logger::log('loginUser_user_updated', [
                        'external_id' => $externalId,
                        'bitrix_user_id' => $bitrixUserId,
                        'update_fields' => $updateFields,
                    ], '/upload/smartperftesting/auth_flow.log');
                }
            }
            
            // Проверяем группу - если пользователя нет в группе, добавляем
            // Используем UserGroupTable::add() для добавления БЕЗ замены всех групп
            // Это эффективнее, чем SetUserGroup(), так как не требует получения всех групп
            if ($groupId > 0)
            {
                // Проверяем, есть ли уже связь через ORM (один запрос)
                $existingGroup = \Bitrix\Main\UserGroupTable::getList([
                    'filter' => [
                        'USER_ID' => $bitrixUserId,
                        'GROUP_ID' => $groupId,
                    ],
                    'limit' => 1,
                ])->fetch();
                
                if (!$existingGroup)
                {
                    // Добавляем пользователя в группу через ORM
                    // Если пользователь уже в группе, будет исключение - обрабатываем его
                    try
                    {
                        \Bitrix\Main\UserGroupTable::add([
                            'USER_ID' => $bitrixUserId,
                            'GROUP_ID' => $groupId,
                        ]);
                        
                        Logger::log('loginUser_add_to_group', [
                            'external_id' => $externalId,
                            'bitrix_user_id' => $bitrixUserId,
                            'group_id' => $groupId,
                        ], '/upload/smartperftesting/auth_flow.log');
                    }
                    catch (\Exception $e)
                    {
                        // Пользователь уже в группе (возможно, добавили параллельно)
                        // Это не критично, просто логируем
                        Logger::log('loginUser_group_already_exists', [
                            'external_id' => $externalId,
                            'bitrix_user_id' => $bitrixUserId,
                            'group_id' => $groupId,
                            'error' => $e->getMessage(),
                        ], '/upload/smartperftesting/auth_flow.log');
                    }
                }
            }
            
            Logger::log('loginUser_already_authorized', [
                'external_id' => $externalId,
                'bitrix_user_id' => $bitrixUserId,
                'xml_id_set' => !empty($userDataFromDB['XML_ID']),
            ], '/upload/smartperftesting/auth_flow.log');
        }
        else
        {
            // 3. Ищем теневого пользователя по XML_ID
            $xmlId = 'EXT_' . $externalId;
            $rsUser = \CUser::GetList('ID', 'ASC', ['XML_ID' => $xmlId]);
            
            if ($rsUser && ($userRow = $rsUser->Fetch()))
            {
                $bitrixUserId = (int)$userRow['ID'];
                
                Logger::log('loginUser_shadow_user_found', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'xml_id' => $xmlId,
                ], '/upload/smartperftesting/auth_flow.log');
            }
            else
            {
                // 4. Создаем нового теневого пользователя
                $user = new \CUser();
                
                // Получаем ID группы из опций модуля
                $groupId = (int)Option::get('smartperftesting', 'external_users_group_id', 0);
                
                // Генерируем случайный пароль (пользователь не будет входить по паролю)
                $password = \Bitrix\Main\Security\Random::getString(32);
                
                $fields = [
                    'LOGIN' => 'perf_course_' . $externalId,
                    'NAME' => $userData['NAME'] ?? 'External',
                    'LAST_NAME' => $userData['LAST_NAME'] ?? 'User',
                    'EMAIL' => $userData['EMAIL'] ?? '',
                    'XML_ID' => $xmlId,
                    'PASSWORD' => $password,
                    'CONFIRM_PASSWORD' => $password,
                    'ACTIVE' => 'Y',
                ];
                
                // Добавляем группу, если она настроена
                if ($groupId > 0)
                {
                    $fields['GROUP_ID'] = [$groupId];
                }
                
                $bitrixUserId = $user->Add($fields);
                
                if (!$bitrixUserId)
                {
                    $errorMessage = $user->LAST_ERROR;
                    Logger::log('loginUser_create_user_error', [
                        'external_id' => $externalId,
                        'error' => $errorMessage,
                    ], '/upload/smartperftesting/auth_flow.log');
                    
                    throw new AuthException(
                        Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_CREATE_USER') . ': ' . $errorMessage
                    );
                }
                
                Logger::log('loginUser_shadow_user_created', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'xml_id' => $xmlId,
                    'group_id' => $groupId,
                ], '/upload/smartperftesting/auth_flow.log');
            }
            
            // 5. Авторизуем пользователя с Remember Me
            if ($bitrixUserId > 0)
            {
                $USER->Authorize($bitrixUserId, true);
                
                Logger::log('loginUser_authorized', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'remember_me' => true,
                ], '/upload/smartperftesting/auth_flow.log');
            }
        }
        
        if (!$bitrixUserId || $bitrixUserId <= 0)
        {
            Logger::log('loginUser_no_bitrix_user_id', [
                'external_id' => $externalId,
            ], '/upload/smartperftesting/auth_flow.log');
            
            return false;
        }
        
        // 6. Синхронизируем таблицу ExternalUserTable
        if (!$extUser)
        {
            // Создаем запись, если её нет
            $addResult = ExternalUserTable::add([
                'EXTERNAL_ID' => $externalId,
                'BITRIX_USER_ID' => $bitrixUserId,
                'NAME' => $userData['NAME'] ?? '',
                'LAST_NAME' => $userData['LAST_NAME'] ?? '',
                'EMAIL' => $userData['EMAIL'] ?? '',
                'WORK_POSITION' => $userData['WORK_POSITION'] ?? '',
                'WORK_DEPARTMENT' => $userData['WORK_DEPARTMENT'] ?? '',
                'DATE_CREATE' => new DateTime(),
            ]);
            
            if (!$addResult->isSuccess())
            {
                Logger::log('loginUser_add_external_user_error', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'errors' => $addResult->getErrorMessages(),
                ], '/upload/smartperftesting/auth_flow.log');
                
                throw new AuthException(implode(', ', $addResult->getErrorMessages()));
            }
            
            Logger::log('loginUser_external_user_created', [
                'external_id' => $externalId,
                'bitrix_user_id' => $bitrixUserId,
            ], '/upload/smartperftesting/auth_flow.log');
        }
        elseif (empty($extUser['BITRIX_USER_ID']))
        {
            // Обновляем запись ТОЛЬКО если BITRIX_USER_ID пуст
            // ВАЖНО: НЕ перезаписываем существующую связь, даже если текущий пользователь другой
            // Это защищает от ситуации, когда админ заходит под чужим EXTERNAL_ID
            // и "портит" связь реального пользователя
            $updateResult = ExternalUserTable::update($extUser['ID'], [
                'BITRIX_USER_ID' => $bitrixUserId,
            ]);

            if (!$updateResult->isSuccess())
            {
                Logger::log('loginUser_update_external_user_error', [
                    'external_id' => $externalId,
                    'bitrix_user_id' => $bitrixUserId,
                    'external_user_id' => $extUser['ID'],
                    'errors' => $updateResult->getErrorMessages(),
                ], '/upload/smartperftesting/auth_flow.log');

                throw new AuthException(implode(', ', $updateResult->getErrorMessages()));
            }

            Logger::log('loginUser_external_user_linked', [
                'external_id' => $externalId,
                'bitrix_user_id' => $bitrixUserId,
                'external_user_id' => $extUser['ID'],
            ], '/upload/smartperftesting/auth_flow.log');
        }
        elseif ((int)$extUser['BITRIX_USER_ID'] !== $bitrixUserId)
        {
            // Связь уже существует с ДРУГИМ пользователем Bitrix
            // НЕ перезаписываем - просто логируем и продолжаем
            // Сессия модуля будет установлена, но связь в БД останется с оригинальным пользователем
            Logger::log('loginUser_link_already_exists_different_user', [
                'external_id' => $externalId,
                'current_bitrix_user_id' => $bitrixUserId,
                'existing_bitrix_user_id' => $extUser['BITRIX_USER_ID'],
                'external_user_id' => $extUser['ID'],
                'action' => 'skipped_update_to_preserve_original_link',
            ], '/upload/smartperftesting/auth_flow.log');
        }
        
        // 7. Устанавливаем EXTERNAL_ID в сессию для обратной совместимости
        $this->setSessionUserId($externalId);
        
        return true;
    }

    /**
     * Завершает идентификацию пользователя используя одноразовый токен.
     * Токен выдается после успешной проверки 2FA кода или при идентификации без 2FA.
     *
     * @param string $identificationToken Токен идентификации.
     * @param int|null $testId ID теста (для поиска активных попыток).
     * @return array Результат операции (успех).
     * @throws AuthException В случае невалидного токена или других ошибок.
     */
    public function completeIdentification(string $identificationToken, ?int $testId = null): array
    {
        // ✅ Используем Bitrix API для работы с сессией (сессия управляется автоматически)
        $session = Application::getInstance()->getSession();
        
        // Валидируем токен и получаем external_id
        $externalId = $this->validateIdentificationToken($identificationToken);
        
        if (!$externalId)
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_TOKEN'));
        }

        // ✅ Регенерируем session_id для защиты от Session Fixation атак
        // Используем стандартный PHP метод, так как Bitrix использует стандартные PHP сессии
        if (session_status() === PHP_SESSION_ACTIVE)
        {
            session_regenerate_id(true);
            
            Logger::log('session_regenerated', [
                'external_id' => $externalId,
                'context' => 'completeIdentification',
                'session_id' => $session->getId(),
            ], '/upload/smartperftesting/auth_flow.log');
        }

        // Получаем данные пользователя для передачи в loginUser
        $userDataFromWebhook = $this->fetchUserDataFromWebhookCorrected($externalId);
        
        // Получаем данные из таблицы, если они есть
        $existingUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
            'select' => ['NAME', 'LAST_NAME', 'EMAIL', 'WORK_POSITION', 'WORK_DEPARTMENT']
        ])->fetch();
        
        // Формируем массив данных пользователя (приоритет у данных из вебхука)
        $userData = [
            'NAME' => $userDataFromWebhook['NAME'] ?? $existingUser['NAME'] ?? '',
            'LAST_NAME' => $userDataFromWebhook['LAST_NAME'] ?? $existingUser['LAST_NAME'] ?? '',
            'EMAIL' => $userDataFromWebhook['EMAIL'] ?? $existingUser['EMAIL'] ?? '',
            'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? $existingUser['WORK_POSITION'] ?? '',
            'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? $existingUser['WORK_DEPARTMENT'] ?? '',
        ];
        
        // ✅ Создаем/связываем пользователя Bitrix и авторизуем его
        $this->loginUser($externalId, $userData);

        // Продолжаем идентификацию с полученным external_id
        return $this->identifyUserInternal($externalId, $testId);
    }

    /**
     * Идентифицирует пользователя без 2FA (устаревший метод, использовать completeIdentification).
     * Оставлен для обратной совместимости.
     * 
     * ВАЖНО: После реализации Shadow User этот метод также вызывает loginUser() для авторизации в Bitrix.
     *
     * @deprecated Использовать completeIdentification() с токеном
     * @param int $externalId ID пользователя в Bitrix24.
     * @param int|null $testId ID теста (для поиска активных попыток).
     * @return array Результат операции (успех).
     * @throws AuthException В случае ошибок валидации.
     */
    public function identifyUser(int $externalId, ?int $testId = null): array
    {
        // Получаем данные пользователя для передачи в loginUser
        $userDataFromWebhook = $this->fetchUserDataFromWebhookCorrected($externalId);
        
        // Получаем данные из таблицы, если они есть
        $existingUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
            'select' => ['NAME', 'LAST_NAME', 'EMAIL', 'WORK_POSITION', 'WORK_DEPARTMENT']
        ])->fetch();
        
        // Формируем массив данных пользователя (приоритет у данных из вебхука)
        $userData = [
            'NAME' => $userDataFromWebhook['NAME'] ?? $existingUser['NAME'] ?? '',
            'LAST_NAME' => $userDataFromWebhook['LAST_NAME'] ?? $existingUser['LAST_NAME'] ?? '',
            'EMAIL' => $userDataFromWebhook['EMAIL'] ?? $existingUser['EMAIL'] ?? '',
            'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? $existingUser['WORK_POSITION'] ?? '',
            'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? $existingUser['WORK_DEPARTMENT'] ?? '',
        ];
        
        // ✅ Создаем/связываем пользователя Bitrix и авторизуем его
        $this->loginUser($externalId, $userData);
        
        return $this->identifyUserInternal($externalId, $testId);
    }

    /**
     * Внутренний метод идентификации пользователя.
     *
     * @param int $externalId ID пользователя в Bitrix24.
     * @param int|null $testId ID теста (для поиска активных попыток).
     * @return array Результат операции (успех).
     * @throws AuthException В случае ошибок валидации.
     */
    private function identifyUserInternal(int $externalId, ?int $testId = null): array
    {
        $externalId = (int)$externalId;
        if ($externalId <= 0) 
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_ID'));
        }

        $existingUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
            'select' => ['ID', 'NAME', 'LAST_NAME', 'EMAIL', 'WORK_POSITION', 'WORK_DEPARTMENT']
        ])->fetch();

        // ✅ Пытаемся получить данные из вебхука, но не бросаем исключение если не получилось
        $userDataFromWebhook = null;
        try {
            $userDataFromWebhook = $this->fetchUserDataFromWebhookCorrected($externalId);
        } catch (\Exception $e) {
            // Если вебхук не настроен или вернул ошибку, просто логируем и продолжаем без данных
            Logger::log('fetchUserDataFromWebhook_failed', [
                'externalId' => $externalId,
                'error' => $e->getMessage(),
            ], '/upload/smartperftesting/auth_flow.log');
        }

        $externalUserRecordId = 0;
        $manualInputRequired = false;
        $userDataToReturn = null; 
        
        if ($existingUser) 
        {
            $externalUserRecordId = $existingUser['ID'];
            if ($userDataFromWebhook) 
            {
                ExternalUserTable::update($externalUserRecordId, [
                    'NAME' => $userDataFromWebhook['NAME'],
                    'LAST_NAME' => $userDataFromWebhook['LAST_NAME'],
                    'EMAIL' => $userDataFromWebhook['EMAIL'],
                    'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? '',
                    'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? '',
                    'DATE_UPDATE' => new DateTime(),
                ]);
            }
        } 
        else 
        {
            // If user doesn't exist in ExternalUserTable, create a new entry
            $fieldsToCreate = [
                'EXTERNAL_ID' => $externalId,
                'DATE_CREATE' => new DateTime(),
                'NAME' => $userDataFromWebhook['NAME'] ?? '',
                'LAST_NAME' => $userDataFromWebhook['LAST_NAME'] ?? '',
                'EMAIL' => $userDataFromWebhook['EMAIL'] ?? '',
                'WORK_POSITION' => $userDataFromWebhook['WORK_POSITION'] ?? '',
                'WORK_DEPARTMENT' => $userDataFromWebhook['WORK_DEPARTMENT'] ?? '',
            ];
            $addResult = ExternalUserTable::add($fieldsToCreate);
            if (!$addResult->isSuccess()) {
                throw new AuthException(implode(', ', $addResult->getErrorMessages()));
            }
            $externalUserRecordId = $addResult->getId();
        }

        // Получаем полные данные пользователя из ExternalUserTable после всех операций
        if ($externalUserRecordId > 0) 
        {
            $updatedUser = ExternalUserTable::query()
                ->where('ID', $externalUserRecordId)
                ->fetch();
            if ($updatedUser) {
                // Используем EXTERNAL_ID из базы или исходный $externalId как fallback
                $externalIdForReturn = $updatedUser['EXTERNAL_ID'] ?? $externalId;
                
                $userDataToReturn = [
                    'id' => $updatedUser['ID'],
                    'external_id' => $externalIdForReturn,
                    'name' => $updatedUser['NAME'],
                    'last_name' => $updatedUser['LAST_NAME'],
                    'email' => $updatedUser['EMAIL'],
                    'work_position' => $updatedUser['WORK_POSITION'] ?? '',
                    'work_department' => $updatedUser['WORK_DEPARTMENT'] ?? '',
                ];
                // ✅ Требуем ручной ввод ТОЛЬКО для новых пользователей без данных
                // Если пользователь уже существует в системе (даже с пустыми данными), авторизуем его
                if (!$existingUser && (empty($updatedUser['NAME']) || empty($updatedUser['LAST_NAME']))) {
                    $manualInputRequired = true;
                }
            } 
            else 
            {
                $manualInputRequired = true;
                $userDataToReturn = null;
            }
        } 
        else 
        {
            $manualInputRequired = true;
            $userDataToReturn = null;
        }

        // ✅ Передаем EXTERNAL_ID, а не ID записи
        $activeAttemptId = $this->getActiveAttemptId($testId, $externalId);

        // Управление сессией при успешной идентификации
        if ($userDataToReturn !== null && isset($userDataToReturn['external_id']) && $userDataToReturn['external_id'] !== null)
        {
            // ✅ В сессию пишем EXTERNAL_ID (ID в Bitrix24), а не ID записи таблицы
            $this->setSessionUserId((int)$userDataToReturn['external_id']);
            
            // ✅ Сбрасываем флаг явного logout при успешной идентификации
            $session = Application::getInstance()->getSession();
            $session->remove('SMART_PERF_TESTING_EXPLICIT_LOGOUT');
        }

        return [
            'status' => 'success',
            'user' => $userDataToReturn,
            'active_attempt_id' => $activeAttemptId,
            'manual_input_required' => $manualInputRequired,
            'external_id_for_manual_input' => $externalId,
        ];
    }

    /**
     * Сохраняет данные пользователя, введенные вручную.
     * EXTERNAL_ID берётся ТОЛЬКО из сессии - это обеспечивает безопасность.
     *
     * @param string $name Имя.
     * @param string $lastName Фамилия.
     * @param string $email Email (необязательно).
     * @return array Результат операции (успех).
     * @throws AuthException В случае ошибок валидации или сохранения.
     */
    public function saveManualUserData(string $name, string $lastName, string $email = ''): array
    {
        // БЕЗОПАСНОСТЬ: EXTERNAL_ID берётся ТОЛЬКО из сессии
        // Это предотвращает подмену ID через параметры запроса
        $externalId = AccessChecker::getExternalUserId();

        // TODO: Логирование для отладки, можно удалить в продакшене
        Logger::log('save_manual_data_start', [
            'external_id' => $externalId,
            'name' => $name,
            'last_name' => $lastName,
        ], '/upload/smartperftesting/auth_flow.log');

        if ($externalId <= 0)
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_SESSION_EXPIRED'));
        }

        if (empty($name) || empty($lastName))
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_REQUIRED_FIELDS'));
        }

        $existingUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
        ])->fetch();

        if ($existingUser) {
            $updateResult = ExternalUserTable::update($existingUser['ID'], [
                'NAME' => $name,
                'LAST_NAME' => $lastName,
                'EMAIL' => $email,
                'DATE_UPDATE' => new DateTime(),
            ]);
            if (!$updateResult->isSuccess()) 
            {
                throw new AuthException(implode(', ', $updateResult->getErrorMessages()));
            }
            $externalUserRecordId = $existingUser['ID'];
        } 
        else 
        {
            $addResult = ExternalUserTable::add([
                'EXTERNAL_ID' => $externalId,
                'NAME' => $name,
                'LAST_NAME' => $lastName,
                'EMAIL' => $email,
                'DATE_CREATE' => new DateTime(),
            ]);
            if (!$addResult->isSuccess()) {
                throw new AuthException(implode(', ', $addResult->getErrorMessages()));
            }
            $externalUserRecordId = $addResult->getId();
        }

        $testId = (int)Context::getCurrent()->getRequest()->get('testId');
        // ✅ Передаем EXTERNAL_ID, а не ID записи
        $activeAttemptId = $this->getActiveAttemptId($testId, $externalId);

        $updatedUser = ExternalUserTable::getById($externalUserRecordId)->fetch();

        $userData = [
            'id' => $updatedUser['ID'],
            'external_id' => $updatedUser['EXTERNAL_ID'],
            'name' => $updatedUser['NAME'],
            'last_name' => $updatedUser['LAST_NAME'],
            'email' => $updatedUser['EMAIL'],
            'work_position' => $updatedUser['WORK_POSITION'] ?? '',
            'work_department' => $updatedUser['WORK_DEPARTMENT'] ?? '',
        ];

        // Управление сессией при успешном сохранении данных
        // ✅ В сессию пишем EXTERNAL_ID (ID в Bitrix24), а не ID записи таблицы
        $this->setSessionUserId($userData['external_id']);

        return [
            'status' => 'success',
            'user' => $userData,
            'active_attempt_id' => $activeAttemptId,
        ];
    }

    /**
     * Возвращает данные пользователя по его внешнему EXTERNAL_ID.
     *
     * @param int $externalId Внешний EXTERNAL_ID пользователя (из Bitrix24).
     * @return array|null Данные пользователя или null, если не найден.
     * @throws AuthException
     */
    public function getUserByExternalId(int $externalId): ?array
    {
        if ($externalId <= 0)
        {
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_INVALID_ID'));
        }

        $user = ExternalUserTable::getList([
            'filter' => ['=EXTERNAL_ID' => $externalId],
            'limit' => 1,
        ])->fetch();

        if (!$user)
        {
            return null;
        }

        return [
            'id' => $user['ID'],
            'external_id' => $user['EXTERNAL_ID'],
            'name' => $user['NAME'],
            'last_name' => $user['LAST_NAME'],
            'email' => $user['EMAIL'],
            'work_position' => $user['WORK_POSITION'] ?? '',
            'work_department' => $user['WORK_DEPARTMENT'] ?? '',
        ];
    }

    /**
     * Возвращает данные для формы авторизации.
     *
     * @return array
     * @throws AuthException
     */
    public function getAuthFormData(): array
    {
        global $APPLICATION;

        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $externalUserId = AccessChecker::getExternalUserId();

        $isUserIdentified = false;
        $identifiedUserName = '';

        if ($externalUserId > 0) {
            $filter = ['EXTERNAL_ID' => $externalUserId];
            $dbUser = ExternalUserTable::getList([
                'filter' => $filter,
                'select' => ['ID', 'EXTERNAL_ID', 'NAME', 'LAST_NAME', 'EMAIL']
            ])->fetch();

            if ($dbUser) {
                $isUserIdentified = true;
                $userName = trim($dbUser['NAME'] . ' ' . $dbUser['LAST_NAME']);
                if (empty($userName)) {
                    $userName = $dbUser['EMAIL'];
                }
                if (empty($userName)) {
                    $userName = Loc::getMessage('SPT_AUTH_FORM_USER_ID_LABEL', ['#ID#' => $dbUser['EXTERNAL_ID']]);
                }
                $identifiedUserName = $userName;
            } else {
                // ✅ Используем Bitrix API для работы с сессией
                Application::getInstance()->getSession()->remove('SMART_PERF_TESTING_EXTERNAL_USER_ID');
                throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_USER_NOT_FOUND'));
            }
        }

        $enableTwoFactorAuth = Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y';
        $isAdmin = AccessChecker::isAdmin();

        return [
            'IS_USER_IDENTIFIED' => $isUserIdentified,
            'IDENTIFIED_USER_NAME' => $identifiedUserName,
            'EXTERNAL_USER_ID' => $externalUserId,
            'ENABLE_TWO_FACTOR_AUTH' => $enableTwoFactorAuth,
            'IS_ADMIN' => $isAdmin,
        ];
    }

    /**
     * Возвращает статус идентификации пользователя и его данные.
     *
     * @return array {
     *     @var bool $IS_USER_IDENTIFIED Идентифицирован ли пользователь.
     *     @var string $IDENTIFIED_USER_NAME Имя идентифицированного пользователя.
     *     @var int $EXTERNAL_USER_ID ID внешнего пользователя.
     * }
     * @throws AuthException
     */
    public function getIdentifiedUserStatusAndData(): array
    {
        // ✅ Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        // Bitrix API автоматически управляет сессией, поэтому session_start() не нужен
        $externalUserId = AccessChecker::getExternalUserId();

        $isUserIdentified = false;
        $identifiedUserName = '';

        if ($externalUserId > 0) {
            $filter = ['EXTERNAL_ID' => $externalUserId];
            $dbUser = ExternalUserTable::getList([
                'filter' => $filter,
                'select' => ['ID', 'EXTERNAL_ID', 'NAME', 'LAST_NAME', 'EMAIL']
            ])->fetch();

            if ($dbUser) {
                $isUserIdentified = true;
                $userName = trim($dbUser['NAME'] . ' ' . $dbUser['LAST_NAME']);
                if (empty($userName)) {
                    $userName = $dbUser['EMAIL'];
                }
                if (empty($userName)) {
                    $userName = Loc::getMessage('SPT_AUTH_FORM_USER_ID_LABEL', ['#ID#' => $dbUser['EXTERNAL_ID']]);
                }
                $identifiedUserName = htmlspecialcharsbx($userName);

                // Логируем успешное определение пользователя
                Logger::log('getIdentifiedUserStatusAndData_success', [
                    'externalUserId' => $externalUserId,
                    'dbUser' => $dbUser,
                ], '/upload/smartperftesting/auth_debug.log');

                Logger::log('session_check_external_id', [
                    'context' => 'AuthService::getIdentifiedUserStatusAndData',
                    'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
                    'externalUserId' => $externalUserId,
                ], '/upload/smartperftesting/auth_flow.log');
            } else {
                Logger::log('getIdentifiedUserStatusAndData_user_not_found', [
                    'externalUserId' => $externalUserId,
                ], '/upload/smartperftesting/auth_debug.log');

                Logger::log('session_unset_external_id', [
                    'context' => 'AuthService::getIdentifiedUserStatusAndData_user_not_found',
                    'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
                    'old_external_id' => $externalUserId,
                ], '/upload/smartperftesting/auth_flow.log');

                // ✅ Используем Bitrix API для работы с сессией
                Application::getInstance()->getSession()->remove('SMART_PERF_TESTING_EXTERNAL_USER_ID');
                throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_USER_NOT_FOUND'));
            }
        } else {
            Logger::log('getIdentifiedUserStatusAndData_no_session', [
                'externalUserId' => $externalUserId,
            ], '/upload/smartperftesting/auth_debug.log');

            Logger::log('session_check_external_id', [
                'context' => 'AuthService::getIdentifiedUserStatusAndData_no_session',
                'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
                'externalUserId' => $externalUserId,
            ], '/upload/smartperftesting/auth_flow.log');
        }

        $result = [
            'IS_USER_IDENTIFIED' => $isUserIdentified,
            'IDENTIFIED_USER_NAME' => $identifiedUserName,
            'EXTERNAL_USER_ID' => $externalUserId,
        ];

        Logger::log('getIdentifiedUserStatusAndData_result', $result, '/upload/smartperftesting/auth_debug.log');

        return $result;
    }

    /**
     * Идентифицирует пользователя с автоматическим выбором режима (2FA или без).
     * Проверяет настройку двухфакторной аутентификации и вызывает соответствующий метод.
     *
     * @param int $externalId ID пользователя в Bitrix24
     * @param int|null $testId ID теста (для поиска активных попыток)
     * @return array Результат операции
     * @throws AuthException В случае ошибок валидации
     */
    public function identifyUserWithAutoMode(int $externalId, ?int $testId = null): array
    {
        $enableTwoFactorAuth = Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y';

        if ($enableTwoFactorAuth)
        {
            return $this->generateAndSendAuthCode($externalId);
        }
        else
        {
            return $this->identifyUser($externalId, $testId);
        }
    }

    /**
     * Устанавливает EXTERNAL_ID пользователя в сессию.
     *
     * @param int $userId EXTERNAL_ID (ID пользователя в Bitrix24, не ID записи таблицы!)
     * @return void
     */
    private function setSessionUserId(int $userId): void
    {
        // ✅ Используем Bitrix API для работы с сессией
        $session = Application::getInstance()->getSession();
        
        $oldSessionId = $session->get('SMART_PERF_TESTING_EXTERNAL_USER_ID');
        $session->set('SMART_PERF_TESTING_EXTERNAL_USER_ID', $userId);
        
        // ✅ Сбрасываем флаг явного logout при установке нового пользователя
        $session->remove('SMART_PERF_TESTING_EXPLICIT_LOGOUT');

        Logger::log('session_set_external_id', [
            'context' => 'AuthService::setSessionUserId',
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            'old_external_id' => $oldSessionId,
            'new_external_id' => $userId,
            'session_id' => $session->getId(),
        ], '/upload/smartperftesting/auth_flow.log');
    }

    /**
     * Удаляет ID пользователя из сессии (выход).
     *
     * @return void
     */
    public function clearSession(): void
    {
        global $USER;

        // Используем Bitrix API для работы с сессией
        $session = Application::getInstance()->getSession();

        $oldSessionId = $session->get('SMART_PERF_TESTING_EXTERNAL_USER_ID');

        // Устанавливаем флаг, что был явный logout (предотвращает восстановление сессии из БД)
        $session->set('SMART_PERF_TESTING_EXPLICIT_LOGOUT', true);

        $session->remove('SMART_PERF_TESTING_EXTERNAL_USER_ID');

        // ВАЖНО: Сбрасываем кэш AccessChecker, чтобы он не возвращал старый ID
        AccessChecker::resetExternalUserId();

        // Разлогиниваем пользователя Bitrix, если он авторизован
        if (is_object($USER) && $USER->IsAuthorized())
        {
            $bitrixUserId = (int)$USER->GetID();
            $USER->Logout();

            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('bitrix_user_logged_out', [
                'context' => 'AuthService::clearSession',
                'bitrix_user_id' => $bitrixUserId,
                'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            ], '/upload/smartperftesting/auth_flow.log');
        }

        // TODO: Логирование для отладки, можно удалить в продакшене
        Logger::log('session_unset_external_id', [
            'context' => 'AuthService::clearSession',
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            'old_external_id' => $oldSessionId,
        ], '/upload/smartperftesting/auth_flow.log');
    }

    /**
     * Вспомогательный метод для получения ID активной попытки.
     *
     * @param int|null $testId ID теста.
     * @param int $externalUserRecordId ID записи пользователя в ExternalUserTable.
     * @return int ID активной попытки или 0.
     */
    /**
     * Получает ID активной попытки прохождения теста.
     *
     * @param int|null $testId ID теста
     * @param int $externalId EXTERNAL_ID (ID пользователя в Bitrix24)
     * @return int ID активной попытки или 0
     */
    private function getActiveAttemptId(?int $testId, int $externalId): int
    {
        if ($testId > 0 && $externalId > 0) {
            $activeAttempt = AttemptTable::getList([
                'filter' => [
                    'TEST_ID' => $testId,
                    'EXTERNAL_USER_ID' => $externalId, // ✅ EXTERNAL_ID из Bitrix24
                    'STATUS' => 'IN_PROGRESS'
                ],
                'order' => ['DATE_START' => 'DESC'],
                'limit' => 1
            ])->fetch();
            if ($activeAttempt) {
                return $activeAttempt['ID'];
            }
        }
        return 0;
    }

    /**
     * Получает данные пользователя из вебхука (исправленная версия).
     *
     * @param int $externalId
     * @return array|null
     * @throws AuthException
     */
    public function fetchUserDataFromWebhookCorrected(int $externalId): ?array
    {
        $webhookUrl = Option::get('smartperftesting', 'webhook_url', '');

        if (empty($webhookUrl)) {
            // Если URL вебхука не настроен, это не ошибка, просто возвращаем null, чтобы пользователь мог ввести данные вручную.
            Logger::log('fetchUserDataFromWebhook', [
                'stage' => 'no_webhook_url',
                'externalId' => $externalId,
            ]);
            return null;
        }

        $separator = (strpos($webhookUrl, '?') !== false) ? '&' : '?';
        $fullUrl = $webhookUrl . $separator . 'FILTER[ID]=' . $externalId;

        try
        {
            $httpClient = new HttpClient();
            $response = $httpClient->get($fullUrl);

            Logger::log('fetchUserDataFromWebhook', [
                'stage' => 'response',
                'externalId' => $externalId,
                'fullUrl' => $fullUrl,
                'rawResponse' => $response,
            ]);

            $data = json_decode($response, true);

            if (!$data || !isset($data['result']) || empty($data['result']))
            {
                Logger::log('fetchUserDataFromWebhook', [
                    'stage' => 'invalid_response',
                    'externalId' => $externalId,
                    'fullUrl' => $fullUrl,
                    'decoded' => $data,
                ]);
                throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_INVALID_RESPONSE'));
            }

            $userData = $data['result'][0] ?? null;
            Logger::log('fetchUserDataFromWebhook', [
                'stage' => 'parsed',
                'externalId' => $externalId,
                'userData' => $userData,
            ]);

            if (!$userData || !is_array($userData)) {
                throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_INVALID_RESPONSE'));
            }

            $workDepartment = '';
            if (isset($userData['UF_DEPARTMENT']) && is_array($userData['UF_DEPARTMENT'])) {
                $workDepartment = implode(',', $userData['UF_DEPARTMENT']);
            }

            return [
                'NAME' => $userData['NAME'] ?? '',
                'LAST_NAME' => $userData['LAST_NAME'] ?? '',
                'EMAIL' => $userData['EMAIL'] ?? '',
                'WORK_POSITION' => $userData['WORK_POSITION'] ?? '',
                'WORK_DEPARTMENT' => $workDepartment,
            ];
        } catch (\Exception $e) {
            Logger::log('fetchUserDataFromWebhook', [
                'stage' => 'exception',
                'externalId' => $externalId,
                'fullUrl' => isset($fullUrl) ? $fullUrl : null,
                'exceptionMessage' => $e->getMessage(),
                'exceptionTrace' => $e->getTraceAsString(),
            ]);
            throw new AuthException(Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_ERROR_WEBHOOK_CALL'), 0, $e);
        }
    }
}
