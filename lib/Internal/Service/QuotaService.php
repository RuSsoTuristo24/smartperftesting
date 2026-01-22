<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Result;
use Bitrix\Main\Error;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Context;
use SmartPerfTesting\Internal\Model\UserTestQuotaTable;
use SmartPerfTesting\Internal\Model\QuotaResetLogTable;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\ExternalUserTable;
use SmartPerfTesting\Internal\Service\Logger;

Loc::loadMessages(__FILE__);

/**
 * Сервис для управления квотами пользователей на прохождение тестов.
 */
class QuotaService
{
    /**
     * Получает ID записи пользователя в таблице smart_perf_testing_external_user по EXTERNAL_ID.
     *
     * @param int $externalId EXTERNAL_ID (авторизационный ID пользователя)
     *
     * @return int|null ID записи или null, если пользователь не найден
     */
    private function getExternalUserRecordId(int $externalId): ?int
    {
        Logger::log('quota_get_user_record_id_start', [
            'external_id' => $externalId,
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/quota_flow.log');

        $externalUser = ExternalUserTable::getList([
            'filter' => ['EXTERNAL_ID' => $externalId],
            'select' => ['ID', 'EXTERNAL_ID', 'NAME', 'LAST_NAME']
        ])->fetch();

        if ($externalUser)
        {
            $recordId = (int)$externalUser['ID'];
            Logger::log('quota_get_user_record_id_found', [
                'external_id' => $externalId,
                'record_id' => $recordId,
                'user_name' => trim(($externalUser['LAST_NAME'] ?? '') . ' ' . ($externalUser['NAME'] ?? '')),
            ], '/upload/smartperftesting/quota_flow.log');
            return $recordId;
        }

        Logger::log('quota_get_user_record_id_not_found', [
            'external_id' => $externalId,
        ], '/upload/smartperftesting/quota_flow.log');

        return null;
    }

    /**
     * Проверяет, может ли пользователь начать новую попытку прохождения теста.
     *
     * @param int $testId ID теста
     * @param int $externalId EXTERNAL_ID (авторизационный ID пользователя из сессии)
     *
     * @return Result Содержит ['can_start' => bool, 'attempts_used' => int, 'max_attempts' => int, 'message' => string]
     */
    public function checkQuota(int $testId, int $externalId): Result
    {
        $result = new Result();

        Logger::log('quota_check_start', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/quota_flow.log');

        // Получаем настройки теста
        $test = TestTable::getById($testId)->fetch();
        if (!$test)
        {
            Logger::log('quota_check_test_not_found', [
                'test_id' => $testId,
                'external_id' => $externalId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_QUOTA_TEST_NOT_FOUND')));
        }

        $maxAttempts = (int)($test['MAX_ATTEMPTS'] ?? 0);

        // Если ограничений нет (0 = неограниченно)
        if ($maxAttempts === 0)
        {
            Logger::log('quota_check_unlimited', [
                'test_id' => $testId,
                'external_id' => $externalId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->setData([
                'can_start' => true,
                'attempts_used' => 0,
                'max_attempts' => 0,
                'message' => ''
            ]);
        }

        // Получаем ID записи пользователя по EXTERNAL_ID
        $externalUserRecordId = $this->getExternalUserRecordId($externalId);
        if (!$externalUserRecordId)
        {
            Logger::log('quota_check_user_not_found', [
                'test_id' => $testId,
                'external_id' => $externalId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_QUOTA_USER_NOT_FOUND')));
        }

        // Получаем или создаём запись квоты
        $quota = UserTestQuotaTable::getList([
            'filter' => [
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalUserRecordId
            ]
        ])->fetch();

        if (!$quota)
        {
            // Создаём новую запись квоты
            Logger::log('quota_check_creating_new', [
                'test_id' => $testId,
                'external_id' => $externalId,
                'external_user_record_id' => $externalUserRecordId,
            ], '/upload/smartperftesting/quota_flow.log');

            $addResult = UserTestQuotaTable::add([
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalUserRecordId,
                'ATTEMPTS_USED' => 0,
                'DATE_CREATE' => new DateTime(),
                'DATE_MODIFY' => new DateTime()
            ]);

            if (!$addResult->isSuccess())
            {
                Logger::log('quota_check_create_error', [
                    'test_id' => $testId,
                    'external_id' => $externalId,
                    'external_user_record_id' => $externalUserRecordId,
                    'errors' => $addResult->getErrorMessages(),
                ], '/upload/smartperftesting/quota_flow.log');
                return $result->addErrors($addResult->getErrors());
            }

            $quota = [
                'ATTEMPTS_USED' => 0
            ];
        }

        $attemptsUsed = (int)$quota['ATTEMPTS_USED'];
        $canStart = $attemptsUsed < $maxAttempts;

        $message = '';
        if (!$canStart)
        {
            $message = Loc::getMessage('SMART_PERF_TESTING_QUOTA_EXCEEDED', [
                '#USED#' => $attemptsUsed,
                '#MAX#' => $maxAttempts
            ]);
        }

        Logger::log('quota_check_result', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'external_user_record_id' => $externalUserRecordId,
            'attempts_used' => $attemptsUsed,
            'max_attempts' => $maxAttempts,
            'can_start' => $canStart,
        ], '/upload/smartperftesting/quota_flow.log');

        return $result->setData([
            'can_start' => $canStart,
            'attempts_used' => $attemptsUsed,
            'max_attempts' => $maxAttempts,
            'message' => $message
        ]);
    }

    /**
     * Увеличивает счётчик использованных попыток.
     *
     * @param int $testId ID теста
     * @param int $externalId EXTERNAL_ID (авторизационный ID пользователя из сессии)
     *
     * @return Result
     */
    public function incrementAttempt(int $testId, int $externalId): Result
    {
        $result = new Result();

        Logger::log('quota_increment_start', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/quota_flow.log');

        // Получаем ID записи пользователя по EXTERNAL_ID
        $externalUserRecordId = $this->getExternalUserRecordId($externalId);
        if (!$externalUserRecordId)
        {
            Logger::log('quota_increment_user_not_found', [
                'test_id' => $testId,
                'external_id' => $externalId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_QUOTA_USER_NOT_FOUND')));
        }

        // Получаем запись квоты
        $quota = UserTestQuotaTable::getList([
            'filter' => [
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalUserRecordId
            ]
        ])->fetch();

        if (!$quota)
        {
            // Создаём новую запись с 1 попыткой
            Logger::log('quota_increment_creating_new', [
                'test_id' => $testId,
                'external_id' => $externalId,
                'external_user_record_id' => $externalUserRecordId,
            ], '/upload/smartperftesting/quota_flow.log');

            $addResult = UserTestQuotaTable::add([
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalUserRecordId,
                'ATTEMPTS_USED' => 1,
                'LAST_ATTEMPT_DATE' => new DateTime(),
                'DATE_CREATE' => new DateTime(),
                'DATE_MODIFY' => new DateTime()
            ]);

            if (!$addResult->isSuccess())
            {
                Logger::log('quota_increment_create_error', [
                    'test_id' => $testId,
                    'external_id' => $externalId,
                    'external_user_record_id' => $externalUserRecordId,
                    'errors' => $addResult->getErrorMessages(),
                ], '/upload/smartperftesting/quota_flow.log');
                return $result->addErrors($addResult->getErrors());
            }

            Logger::log('quota_increment_created', [
                'test_id' => $testId,
                'external_id' => $externalId,
                'external_user_record_id' => $externalUserRecordId,
                'quota_id' => $addResult->getId(),
                'attempts_used' => 1,
            ], '/upload/smartperftesting/quota_flow.log');

            return $result;
        }

        $attemptsBefore = (int)$quota['ATTEMPTS_USED'];
        $attemptsAfter = $attemptsBefore + 1;

        // Увеличиваем счётчик
        $updateResult = UserTestQuotaTable::update($quota['ID'], [
            'ATTEMPTS_USED' => $attemptsAfter,
            'LAST_ATTEMPT_DATE' => new DateTime(),
            'DATE_MODIFY' => new DateTime()
        ]);

        if (!$updateResult->isSuccess())
        {
            Logger::log('quota_increment_update_error', [
                'test_id' => $testId,
                'external_id' => $externalId,
                'external_user_record_id' => $externalUserRecordId,
                'quota_id' => $quota['ID'],
                'errors' => $updateResult->getErrorMessages(),
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->addErrors($updateResult->getErrors());
        }

        Logger::log('quota_increment_success', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'external_user_record_id' => $externalUserRecordId,
            'quota_id' => $quota['ID'],
            'attempts_before' => $attemptsBefore,
            'attempts_after' => $attemptsAfter,
        ], '/upload/smartperftesting/quota_flow.log');

        return $result;
    }

    /**
     * Сбрасывает попытки для пользователя (или группы пользователей).
     *
     * @param int $testId ID теста
     * @param int|array $externalUserIds ID записи внешнего пользователя в таблице smart_perf_testing_external_user (или массив ID)
     * @param int|null $adminUserId ID администратора, выполнившего сброс (NULL = автоматический)
     * @param string|null $reason Причина сброса
     *
     * @return Result
     */
    public function resetQuota(int $testId, $externalUserIds, ?int $adminUserId = null, ?string $reason = null): Result
    {
        $result = new Result();
        $userIds = is_array($externalUserIds) ? $externalUserIds : [$externalUserIds];
        $resetType = $adminUserId ? 'MANUAL' : 'AUTO';

        Logger::log('quota_reset_start', [
            'test_id' => $testId,
            'user_ids' => $userIds,
            'admin_user_id' => $adminUserId,
            'reset_type' => $resetType,
            'reason' => $reason,
            'users_count' => count($userIds),
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/quota_flow.log');

        foreach ($userIds as $userId)
        {
            Logger::log('quota_reset_user_start', [
                'test_id' => $testId,
                'user_record_id' => $userId,
            ], '/upload/smartperftesting/quota_flow.log');

            // Шаг 1: Завершаем все активные попытки для данного теста и пользователя
            $this->closeActiveAttempts($testId, $userId);

            // Шаг 2: Получаем текущую квоту
            $quota = UserTestQuotaTable::getList([
                'filter' => [
                    'TEST_ID' => $testId,
                    'EXTERNAL_USER_ID' => $userId
                ]
            ])->fetch();

            $attemptsBefore = $quota ? (int)$quota['ATTEMPTS_USED'] : 0;

            // Шаг 3: Обнуляем попытки
            if ($quota)
            {
                $updateResult = UserTestQuotaTable::update($quota['ID'], [
                    'ATTEMPTS_USED' => 0,
                    'DATE_MODIFY' => new DateTime()
                ]);

                if (!$updateResult->isSuccess())
                {
                    Logger::log('quota_reset_update_error', [
                        'test_id' => $testId,
                        'user_record_id' => $userId,
                        'quota_id' => $quota['ID'],
                        'errors' => $updateResult->getErrorMessages(),
                    ], '/upload/smartperftesting/quota_flow.log');
                }
                else
                {
                    Logger::log('quota_reset_updated', [
                        'test_id' => $testId,
                        'user_record_id' => $userId,
                        'quota_id' => $quota['ID'],
                        'attempts_before' => $attemptsBefore,
                        'attempts_after' => 0,
                    ], '/upload/smartperftesting/quota_flow.log');
                }
            }
            else
            {
                Logger::log('quota_reset_no_quota', [
                    'test_id' => $testId,
                    'user_record_id' => $userId,
                ], '/upload/smartperftesting/quota_flow.log');
            }

            // Шаг 4: Логируем сброс
            $logResult = QuotaResetLogTable::add([
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $userId,
                'ADMIN_USER_ID' => $adminUserId,
                'ATTEMPTS_BEFORE' => $attemptsBefore,
                'RESET_TYPE' => $resetType,
                'REASON' => $reason,
                'DATE_CREATE' => new DateTime()
            ]);

            if (!$logResult->isSuccess())
            {
                Logger::log('quota_reset_log_error', [
                    'test_id' => $testId,
                    'user_record_id' => $userId,
                    'errors' => $logResult->getErrorMessages(),
                ], '/upload/smartperftesting/quota_flow.log');
            }

            Logger::log('quota_reset_user_complete', [
                'test_id' => $testId,
                'user_record_id' => $userId,
                'attempts_before' => $attemptsBefore,
            ], '/upload/smartperftesting/quota_flow.log');
        }

        Logger::log('quota_reset_complete', [
            'test_id' => $testId,
            'users_count' => count($userIds),
        ], '/upload/smartperftesting/quota_flow.log');

        return $result;
    }

    /**
     * Завершает все активные попытки пользователя для данного теста.
     *
     * @param int $testId ID теста
     * @param int $externalUserRecordId ID записи внешнего пользователя в таблице smart_perf_testing_external_user
     *
     * @return void
     */
    private function closeActiveAttempts(int $testId, int $externalUserRecordId): void
    {
        Logger::log('quota_close_attempts_start', [
            'test_id' => $testId,
            'external_user_record_id' => $externalUserRecordId,
        ], '/upload/smartperftesting/quota_flow.log');

        // Получаем EXTERNAL_ID (авторизационный ID) из записи пользователя
        // В AttemptTable связь настроена на EXTERNAL_ID, а не на ID записи
        $externalUser = ExternalUserTable::getById($externalUserRecordId)->fetch();
        
        if (!$externalUser || !isset($externalUser['EXTERNAL_ID']))
        {
            Logger::log('quota_close_attempts_user_not_found', [
                'test_id' => $testId,
                'external_user_record_id' => $externalUserRecordId,
            ], '/upload/smartperftesting/quota_flow.log');
            return; // Пользователь не найден, выходим
        }
        
        $externalId = (int)$externalUser['EXTERNAL_ID'];
        
        Logger::log('quota_close_attempts_user_found', [
            'test_id' => $testId,
            'external_user_record_id' => $externalUserRecordId,
            'external_id' => $externalId,
        ], '/upload/smartperftesting/quota_flow.log');
        
        // Получаем все активные попытки по EXTERNAL_ID
        $activeAttempts = AttemptTable::getList([
            'filter' => [
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalId,
                'STATUS' => 'IN_PROGRESS'
            ],
            'select' => ['ID', 'STATUS', 'DATE_START']
        ])->fetchAll();

        // Для отладки: получаем все попытки (не только активные) для полной картины
        $allAttempts = AttemptTable::getList([
            'filter' => [
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalId
            ],
            'select' => ['ID', 'STATUS', 'DATE_START', 'DATE_FINISH'],
            'order' => ['DATE_START' => 'DESC'],
            'limit' => 5
        ])->fetchAll();

        Logger::log('quota_close_attempts_found', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'active_attempts_count' => count($activeAttempts),
            'active_attempt_ids' => array_column($activeAttempts, 'ID'),
            'all_recent_attempts' => array_map(function($attempt) {
                return [
                    'id' => $attempt['ID'],
                    'status' => $attempt['STATUS'],
                    'date_start' => $attempt['DATE_START'] ? $attempt['DATE_START']->format('Y-m-d H:i:s') : null,
                    'date_finish' => $attempt['DATE_FINISH'] ? $attempt['DATE_FINISH']->format('Y-m-d H:i:s') : null,
                ];
            }, $allAttempts),
        ], '/upload/smartperftesting/quota_flow.log');

        // Завершаем каждую попытку
        foreach ($activeAttempts as $attempt)
        {
            $updateResult = AttemptTable::update($attempt['ID'], [
                'STATUS' => 'FAILED',
                'DATE_FINISH' => new DateTime()
            ]);

            if (!$updateResult->isSuccess())
            {
                Logger::log('quota_close_attempts_update_error', [
                    'test_id' => $testId,
                    'external_id' => $externalId,
                    'attempt_id' => $attempt['ID'],
                    'errors' => $updateResult->getErrorMessages(),
                ], '/upload/smartperftesting/quota_flow.log');
            }
            else
            {
                Logger::log('quota_close_attempts_closed', [
                    'test_id' => $testId,
                    'external_id' => $externalId,
                    'attempt_id' => $attempt['ID'],
                ], '/upload/smartperftesting/quota_flow.log');
            }
        }

        // Инвалидируем кэш статистики пользователя, если были закрыты попытки
        if (!empty($activeAttempts))
        {
            TestListService::invalidateUserStatsCache($externalId);
        }

        Logger::log('quota_close_attempts_complete', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'closed_count' => count($activeAttempts),
        ], '/upload/smartperftesting/quota_flow.log');
    }

    /**
     * Получает информацию о квоте пользователя.
     *
     * @param int $testId ID теста
     * @param int $externalId EXTERNAL_ID (авторизационный ID пользователя из сессии)
     *
     * @return Result Содержит массив с данными квоты
     */
    public function getQuotaInfo(int $testId, int $externalId): Result
    {
        $result = new Result();

        Logger::log('quota_get_info_start', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/quota_flow.log');

        // Получаем ID записи пользователя по EXTERNAL_ID
        $externalUserRecordId = $this->getExternalUserRecordId($externalId);
        if (!$externalUserRecordId)
        {
            Logger::log('quota_get_info_user_not_found', [
                'test_id' => $testId,
                'external_id' => $externalId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->setData([
                'attempts_used' => 0,
                'last_attempt_date' => null
            ]);
        }

        $quota = UserTestQuotaTable::getList([
            'filter' => [
                'TEST_ID' => $testId,
                'EXTERNAL_USER_ID' => $externalUserRecordId
            ]
        ])->fetch();

        if (!$quota)
        {
            Logger::log('quota_get_info_no_quota', [
                'test_id' => $testId,
                'external_id' => $externalId,
                'external_user_record_id' => $externalUserRecordId,
            ], '/upload/smartperftesting/quota_flow.log');
            return $result->setData([
                'attempts_used' => 0,
                'last_attempt_date' => null
            ]);
        }

        Logger::log('quota_get_info_result', [
            'test_id' => $testId,
            'external_id' => $externalId,
            'external_user_record_id' => $externalUserRecordId,
            'quota_id' => $quota['ID'],
            'attempts_used' => $quota['ATTEMPTS_USED'],
            'last_attempt_date' => $quota['LAST_ATTEMPT_DATE'] ? $quota['LAST_ATTEMPT_DATE']->format('Y-m-d H:i:s') : null,
        ], '/upload/smartperftesting/quota_flow.log');

        return $result->setData($quota);
    }
}

