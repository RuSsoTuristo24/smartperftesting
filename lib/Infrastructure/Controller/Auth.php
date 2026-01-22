<?php
namespace SmartPerfTesting\Infrastructure\Controller;

use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Context;
use Bitrix\Main\Config\Option;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Service\RateLimitService;
use SmartPerfTesting\Internal\Exception\AuthException;
use SmartPerfTesting\Internal\Access\AccessChecker;

Loc::loadMessages(__FILE__);

/**
 * Контроллер для обработки AJAX-запросов, связанных с аутентификацией пользователей.
 */
class Auth extends Controller
{
    /**
     * @var RateLimitService
     */
    private RateLimitService $rateLimitService;

    public function __construct(\Bitrix\Main\Request $request = null)
    {
        parent::__construct($request);
        $this->rateLimitService = new RateLimitService();
    }

    public function configureActions(): array
    {
        // Добавляем проверку подключения модуля здесь
        if (!Loader::includeModule('smartperftesting'))
        {
            throw new \Bitrix\Main\SystemException('Module smartperftesting not installed.');
        }

        // Для публичных методов авторизации НЕ добавляем ActionFilter\Authentication,
        // чтобы разрешить неавторизованным пользователям вызывать эти методы.
        // Оставляем только CSRF защиту (BX.ajax.runAction автоматически передаёт sessid)
        $publicPrefilters = [
            'prefilters' => [
                new ActionFilter\Csrf(),
            ],
        ];

        return [
            'identifyUser' => $publicPrefilters,
            'checkAuthCode' => $publicPrefilters,
            'saveManualUserData' => $publicPrefilters,
            'logout' => $publicPrefilters,
            'generateNewCode' => $publicPrefilters,
            'completeIdentification' => $publicPrefilters,
            'heartbeat' => $publicPrefilters,
        ];
    }

    /**
     * Обрабатывает запрос на идентификацию пользователя.
     *
     * @param string $externalId ID внешнего пользователя.
     * @param string|null $testId ID теста (опционально).
     * @return array Результат операции (успех/ошибка).
     */
    public function identifyUserAction(string $externalId, ?string $testId = null): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Rate Limiting проверка
            $this->rateLimitService->checkOrThrow(RateLimitService::ACTION_IDENTIFY);

            $authService = new AuthService();
            $enableTwoFactorAuth = Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y';

            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('identifyUserAction_start', [
                'externalId' => $externalId,
                'testId' => $testId,
                'enableTwoFactorAuth' => $enableTwoFactorAuth,
            ], '/upload/smartperftesting/auth_debug.log');

            if ($enableTwoFactorAuth)
            {
                // Если 2FA включена, генерируем и отправляем код
                $authServiceResult = $authService->generateAndSendAuthCode((int)$externalId);

                // Формируем ответ для фронтенда в случае 2FA
                $response = [
                    'status' => 'success',
                    'is_user_identified' => false,
                    'identified_user_name' => '',
                    'external_user_id' => (int)$externalId,
                    'enable_two_factor_auth' => true,
                    'is_admin' => AccessChecker::isAdmin(),
                    'manual_input_required' => false,
                    'external_id_for_manual_input' => (int)$externalId,
                    'message' => $authServiceResult['message'] ?? '',
                ];
            }
            else
            {
                // Без 2FA - генерируем токен для безопасной идентификации
                $authServiceResult = $authService->identifyUser((int)$externalId, (int)$testId ?: null);

                // Генерируем токен идентификации
                $identificationToken = $authService->generateIdentificationToken((int)$externalId);

                // Формируем ответ для фронтенда с токеном
                $response = [
                    'status' => 'success',
                    'identification_token' => $identificationToken,
                    'is_user_identified' => !empty($authServiceResult['user']),
                    'identified_user_name' => trim(($authServiceResult['user']['name'] ?? '') . ' ' . ($authServiceResult['user']['last_name'] ?? '')),
                    'external_user_id' => $authServiceResult['user']['external_id'] ?? (int)$externalId,
                    'enable_two_factor_auth' => false,
                    'is_admin' => AccessChecker::isAdmin(),
                    'manual_input_required' => $authServiceResult['manual_input_required'] ?? false,
                    'external_id_for_manual_input' => $authServiceResult['external_id_for_manual_input'] ?? (int)$externalId,
                ];
            }

            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('identifyUserAction_response', $response, '/upload/smartperftesting/auth_debug.log');
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
                'manual_input_required' => ($e->getCode() === AuthException::ERROR_CODE_USER_NOT_FOUND),
                'external_id_for_manual_input' => (int)$externalId,
                'is_user_identified' => false,
                'enable_two_factor_auth' => Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y',
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        return $response;
    }

    /**
     * Завершает идентификацию пользователя используя токен.
     *
     * @param string $identificationToken Токен идентификации.
     * @param string|null $testId ID теста (опционально).
     * @return array Результат операции.
     */
    public function completeIdentificationAction(string $identificationToken, ?string $testId = null): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Rate Limiting проверка
            $this->rateLimitService->checkOrThrow(RateLimitService::ACTION_COMPLETE_IDENTIFICATION);

            $authService = new AuthService();
            $authData = $authService->completeIdentification($identificationToken, (int)$testId ?: null);

            // При успешной авторизации сбрасываем все счётчики rate limit для этого IP
            $this->rateLimitService->resetAll();

            $response = [
                'status' => 'success',
                'is_user_identified' => !empty($authData['user']),
                'identified_user_name' => trim(($authData['user']['name'] ?? '') . ' ' . ($authData['user']['last_name'] ?? '')),
                'external_user_id' => $authData['user']['external_id'] ?? 0,
                'enable_two_factor_auth' => false,
                'is_admin' => AccessChecker::isAdmin(),
                'manual_input_required' => $authData['manual_input_required'] ?? false,
            ];

            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('completeIdentificationAction_success', [
                'external_user_id' => $response['external_user_id'],
            ], '/upload/smartperftesting/auth_debug.log');
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        return $response;
    }

    /**
     * Обрабатывает запрос на генерацию и отправку нового кода авторизации.
     *
     * @param string $externalId ID внешнего пользователя.
     * @param string|null $testId ID теста (опционально).
     * @return array Результат операции (успех/ошибка).
     */
    public function generateNewCodeAction(string $externalId, ?string $testId = null): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Rate Limiting проверка
            $this->rateLimitService->checkOrThrow(RateLimitService::ACTION_GENERATE_CODE);

            $authService = new AuthService();
            $authServiceResult = $authService->generateAndSendAuthCode((int)$externalId);

            if ($authServiceResult['status'] === 'success')
            {
                $response = [
                    'status' => 'success',
                    'message' => $authServiceResult['message'] ?? Loc::getMessage('SPT_AUTH_FORM_CODE_SENT_TO_CHAT'),
                ];
            }
            else
            {
                $response['message'] = $authServiceResult['message'] ?? Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR');
            }
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        // TODO: Логирование для отладки, можно удалить в продакшене
        \SmartPerfTesting\Internal\Service\Logger::log('generateNewCode_response', $response);

        return $response;
    }

    /**
     * Обрабатывает запрос на проверку кода авторизации.
     *
     * @param string $externalId ID внешнего пользователя.
     * @param string $code Код авторизации.
     * @param string|null $testId ID теста (опционально).
     * @return array Результат операции (успех).
     */
    public function checkAuthCodeAction(string $externalId, string $code, ?string $testId = null): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Rate Limiting проверка (важно для защиты от brute-force кода!)
            $this->rateLimitService->checkOrThrow(RateLimitService::ACTION_CHECK_CODE);

            $authService = new AuthService();
            $authData = $authService->checkAuthCode((int)$externalId, $code, (int)$testId ?: null);

            // Токен уже сгенерирован в checkAuthCode, просто передаём фронтенду
            $response = [
                'status' => 'success',
                'identification_token' => $authData['identification_token'],
                'is_user_identified' => !empty($authData['user']),
                'identified_user_name' => trim(($authData['user']['name'] ?? '') . ' ' . ($authData['user']['last_name'] ?? '')),
                'external_user_id' => $authData['user']['external_id'] ?? (int)$externalId,
                'enable_two_factor_auth' => false,
                'is_admin' => AccessChecker::isAdmin(),
                'manual_input_required' => $authData['manual_input_required'] ?? false,
            ];

            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('checkAuthCodeAction', [
                'externalId' => $externalId,
                'authDataStatus' => $authData['status'] ?? null,
                'has_token' => !empty($authData['identification_token']),
            ], '/upload/smartperftesting/auth_debug.log');
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        return $response;
    }

    /**
     * Обрабатывает запрос на сохранение данных пользователя, введенных вручную.
     *
     * @param string $name Имя пользователя.
     * @param string $lastName Фамилия пользователя.
     * @param string $email Email пользователя (опционально).
     * @param string|null $testId ID теста (опционально).
     * @return array Результат операции (успех/ошибка).
     */
    public function saveManualUserDataAction(string $name, string $lastName, string $email = '', ?string $testId = null): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Rate Limiting проверка
            $this->rateLimitService->checkOrThrow(RateLimitService::ACTION_SAVE_MANUAL);

            $authService = new AuthService();
            // ВАЖНО: externalId больше НЕ передаётся как параметр, берётся только из сессии
            $authData = $authService->saveManualUserData($name, $lastName, $email);

            // Генерируем токен для завершения идентификации
            $identificationToken = $authService->generateIdentificationToken($authData['user']['external_id']);

            $response = [
                'status' => 'success',
                'identification_token' => $identificationToken,
                'is_user_identified' => !empty($authData['user']),
                'identified_user_name' => trim(($authData['user']['name'] ?? '') . ' ' . ($authData['user']['last_name'] ?? '')),
                'external_user_id' => $authData['user']['external_id'] ?? 0,
            ];

            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('saveManualUserDataAction_success', [
                'external_user_id' => $response['external_user_id'],
            ], '/upload/smartperftesting/auth_debug.log');
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        return $response;
    }

    /**
     * Обрабатывает запрос на выход пользователя.
     *
     * @return array Результат операции (успех/ошибка).
     */
    public function logoutAction(): array
    {
        $response = ['status' => 'error', 'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')];

        try
        {
            // Очищаем сессию через AuthService
            $authService = new AuthService();
            $authService->clearSession();

            $response = ['status' => 'success', 'message' => Loc::getMessage('SMART_PERF_TESTING_AUTH_SERVICE_LOGGED_OUT')];
        }
        catch (AuthException $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
        catch (\Exception $e)
        {
            $response = [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()]],
            ];
        }

        return $response;
    }

    /**
     * Heartbeat-метод для обновления PHP-сессии.
     * Просто вызывает AccessChecker::getExternalUserId(), что обновляет сессию через обращение к ней.
     * Если сессия потеряна, возвращает статус 'session_expired'.
     *
     * @return array Результат операции.
     */
    public function heartbeatAction(): array
    {
        try
        {
            // Вызываем getExternalUserId() - это обновит сессию, если она активна
            $externalUserId = AccessChecker::getExternalUserId();

            // Если пользователь не идентифицирован (сессия потеряна), возвращаем специальный статус
            if ($externalUserId <= 0)
            {
                return [
                    'status' => 'session_expired',
                    'message' => Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED') ?? 'Session expired'
                ];
            }

            return ['status' => 'success'];
        }
        catch (\Exception $e)
        {
            return [
                'status' => 'error',
                'message' => Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR')
            ];
        }
    }
}
