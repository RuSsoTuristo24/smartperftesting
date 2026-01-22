<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Use-операторы должны быть здесь, вне блока if, но после Loader::includeModule
use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\Contract\Controllerable;
use SmartPerfTesting\Internal\Service\TestingPassService;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Service\QuotaService;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Access\AccessChecker;

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент прохождения теста модуля smartperftesting.
 *
 * Отвечает за:
 * - получение начальных данных теста через TestingPassService;
 * - передачу данных в шаблон;
 * - обработку AJAX-действий прохождения теста (startTest, saveAnswer, checkInstant и др.);
 * - отображение результатов всех попыток пользователя (режим IS_RESULTS_MODE).
 */
class SmartPerfTestingPassComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с прохождением тестов.
     *
     * @var TestingPassService
     */
    private TestingPassService $testingPassService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->testingPassService = new TestingPassService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [
            'startTest' => ['prefilters' => []],
            'saveAnswer' => ['prefilters' => []],
            'checkInstant' => ['prefilters' => []],
            'skipQuestion' => ['prefilters' => []],
            'resumeTest' => ['prefilters' => []],
            'finishTestByTimer' => ['prefilters' => []],
            'openQuestion' => ['prefilters' => []],
            'skipToQuestion' => ['prefilters' => []],
            'getQuestionStatuses' => ['prefilters' => []],
            'finishTestEarly' => ['prefilters' => []],
        ];
    }

    /**
     * Подготовка параметров компонента.
     *
     * @param array $arParams
     *
     * @return array
     */
    public function onPrepareComponentParams($arParams): array
    {
        $arParams['TEST_ID'] = (int)($arParams['TEST_ID'] ?? 0);
        if ($arParams['TEST_ID'] <= 0)
        {
            $request = Context::getCurrent()->getRequest();
            $arParams['TEST_ID'] = (int)$request->get('test_id');
        }
        $arParams['IS_RESULTS_MODE'] = $arParams['IS_RESULTS_MODE'] ?? 'N';

        return $arParams;
    }

    /**
     * Выполнение компонента: получение данных теста и подключение шаблона.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        CJSCore::Init(['ui.common']); // Инициализация JS-ядра Bitrix для работы с BX.message()

        $this->arResult['IS_RESULTS_MODE'] = $this->arParams['IS_RESULTS_MODE'];
        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $externalUserId = AccessChecker::getExternalUserId();
        $this->arResult['EXTERNAL_USER_ID'] = $externalUserId;
        $this->arResult['IS_ADMIN'] = AccessChecker::isAdmin();
        $this->arResult['SAVE_ADMIN_AI_COMMENT'] = ($this->arResult['TEST']['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y' ? 'Y' : 'N';

        global $APPLICATION;

        // Проверяем валидность externalUserId, если он есть в сессии
        if ($externalUserId > 0)
        {
            $authService = new AuthService();
            $user = $authService->getUserByExternalId($externalUserId);
            if (!$user)
            {
                // Пользователь не найден в базе данных, хотя externalUserId есть в сессии.
                // Это может произойти, если таблица была очищена или ID устарел.
                \SmartPerfTesting\Internal\Service\Logger::log('session_unset_external_id_skipped', [
                    'context' => 'TestingPass::executeComponent_user_not_found',
                    'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
                    'old_external_id' => Application::getInstance()->getSession()->get('SMART_PERF_TESTING_EXTERNAL_USER_ID'),
                ], '/upload/smartperftesting/auth_flow.log');
            }
        }

        if ($this->arResult['IS_RESULTS_MODE'] === 'Y')
        {
            // Режим отображения результатов
            if ($externalUserId <= 0)
            {
                ShowError(Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED'));
                $this->arResult['USER_NOT_IDENTIFIED'] = true;
                $this->includeComponentTemplate();

                return;
            }

            $serviceResult = $this->testingPassService->getUsersAllAttempts($externalUserId);

            if (!$serviceResult->isSuccess())
            {
                foreach ($serviceResult->getErrors() as $error)
                {
                    ShowError($error->getMessage());
                }
                $this->arResult['USER_NOT_IDENTIFIED'] = true;
            }
            else
            {
                $data = $serviceResult->getData();
                $this->arResult['USER_ATTEMPTS'] = $data['attempts'] ?? [];
            }
            $this->includeComponentTemplate();

            return;
        }

        // Проверяем квоту попыток (только для идентифицированных пользователей и не-администраторов)
        $testId = (int)$this->arParams['TEST_ID'];
        if ($externalUserId > 0 && !$this->arResult['IS_ADMIN'] && $testId > 0)
        {
            $quotaService = new QuotaService();
            $quotaCheck = $quotaService->checkQuota($testId, $externalUserId);
            
            if ($quotaCheck->isSuccess())
            {
                $quotaData = $quotaCheck->getData();
                if (!$quotaData['can_start'])
                {
                    ShowError($quotaData['message']);
                    $this->arResult['QUOTA_EXCEEDED'] = true;
                    $this->includeComponentTemplate();
                    return;
                }
            }
        }

        try
        {
            $serviceResult = $this->testingPassService->getInitialData($testId);

            if (!$serviceResult->isSuccess())
            {
                foreach ($serviceResult->getErrors() as $error)
                {
                    ShowError($error->getMessage());
                }

                return;
            }

            $data = $serviceResult->getData();
            $this->arResult['TEST'] = $data['TEST'];
            $this->arResult['CHECK_MODE'] = $data['CHECK_MODE'];
            $this->arResult['ACTIVE_ATTEMPTS'] = $data['ACTIVE_ATTEMPTS'] ?? [];
            $this->arResult['FINISHED_ATTEMPTS'] = $data['FINISHED_ATTEMPTS'] ?? [];
            
            // Дополнительная проверка квоты после получения данных теста (на случай, если первая проверка не сработала)
            if ($externalUserId > 0 && !$this->arResult['IS_ADMIN'] && $testId > 0 && !empty($this->arResult['TEST']))
            {
                $quotaService = new QuotaService();
                $quotaCheck = $quotaService->checkQuota($testId, $externalUserId);
                
                if ($quotaCheck->isSuccess())
                {
                    $quotaData = $quotaCheck->getData();
                    if (!$quotaData['can_start'])
                    {
                        $this->arResult['QUOTA_EXCEEDED'] = true;
                    }
                }
            }

            // Проверяем валидность attemptId, если он был передан в запросе
            $request = Context::getCurrent()->getRequest();
            $attemptIdFromRequest = (int)$request->get('attempt_id');
            if ($attemptIdFromRequest > 0)
            {
                $foundAttempt = AttemptTable::getList([
                    'filter' => [
                        'ID' => $attemptIdFromRequest,
                        'EXTERNAL_USER_ID' => $externalUserId,
                    ],
                    'limit' => 1,
                ])->fetch();

                if (!$foundAttempt)
                {
                    // Если попытка не найдена или не принадлежит пользователю, очищаем параметр
                    LocalRedirect($APPLICATION->GetCurPageParam('', ['attempt_id']));

                    return;
                }

                // Если найдена, устанавливаем ее как активную попытку для JS
                $this->arResult['ACTIVE_ATTEMPTS'] = [$foundAttempt];
            }
        }
        catch (\Exception $e)
        {
            ShowError($e->getMessage());

            return;
        }

        $this->includeComponentTemplate();
    }


    /**
     * Преобразует ошибки Result в формат для AJAX-ответа.
     *
     * @param \Bitrix\Main\Result $result
     *
     * @return array
     */
    private function formatErrorsForAjax(\Bitrix\Main\Result $result): array
    {
        $errors = [];
        foreach ($result->getErrors() as $error)
        {
            $errors[] = ['message' => $error->getMessage()];
        }

        return $errors;
    }

    /**
     * Обертка для выполнения AJAX-действий с единообразной обработкой ошибок.
     *
     * @param callable $action Функция, возвращающая Result или массив данных.
     *
     * @return array Форматированный ответ для AJAX.
     */
    private function executeAjaxAction(callable $action): array
    {
        try
        {
            $result = $action();
            
            if ($result instanceof \Bitrix\Main\Result)
            {
                if (!$result->isSuccess())
                {
                    return [
                        'status' => 'error',
                        'errors' => $this->formatErrorsForAjax($result),
                    ];
                }
                
                return ['status' => 'success'] + $result->getData();
            }
            
            return ['status' => 'success'] + $result;
        }
        catch (\Exception $e)
        {
            return [
                'status' => 'error',
                'errors' => [['message' => $e->getMessage()]],
            ];
        }
    }

    /**
     * AJAX-действие начала новой попытки прохождения теста.
     *
     * @return array
     */
    public function startTestAction(): array
    {
        return $this->executeAjaxAction(function()
        {
            $testId = (int)$this->arParams['TEST_ID'];
            if ($testId <= 0)
            {
                $request = Context::getCurrent()->getRequest();
                $testId = (int)$request->get('testId');
            }
            
            return $this->testingPassService->startTest($testId);
        });
    }

    /**
     * AJAX-действие сохранения ответа и получения следующего вопроса.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $answer Ответ пользователя.
     *
     * @return array
     */
    public function saveAnswerAction(int $attemptId, int $questionId, $answer): array
    {
        return $this->executeAjaxAction(function() use ($attemptId, $questionId, $answer)
        {
            return $this->testingPassService->saveAnswer($attemptId, $questionId, $answer);
        });
    }

    /**
     * AJAX-действие мгновенной проверки ответа (для режима instant).
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $answer Ответ пользователя.
     *
     * @return array
     */
    public function checkInstantAction(int $attemptId, int $questionId, $answer): array
    {
        return $this->executeAjaxAction(function() use ($attemptId, $questionId, $answer)
        {
            return $this->testingPassService->checkInstant($attemptId, $questionId, $answer);
        });
    }

    /**
     * AJAX-действие пропуска вопроса (для режима instant).
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $lastAnswer Последний ответ пользователя (опционально).
     *
     * @return array
     */
    public function skipQuestionAction(int $attemptId, int $questionId, $lastAnswer = null): array
    {
        return $this->executeAjaxAction(function() use ($attemptId, $questionId, $lastAnswer)
        {
            return $this->testingPassService->skipQuestion($attemptId, $questionId, $lastAnswer);
        });
    }

    /**
     * AJAX-действие возобновления прерванной попытки прохождения теста.
     *
     * @param int $attemptId ID попытки.
     *
     * @return array
     */
    public function resumeTestAction(int $attemptId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId)
        {
            return $this->testingPassService->resumeTest($attemptId);
        });
    }

    /**
     * AJAX-действие завершения теста по истечении времени.
     *
     * @param int $attemptId ID попытки.
     *
     * @return array
     */
    public function finishTestByTimerAction(int $attemptId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId)
        {
            return $this->testingPassService->finishTestByTimer($attemptId);
        });
    }

    /**
     * AJAX-действие открытия вопроса для ответа.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     *
     * @return array
     */
    public function openQuestionAction(int $attemptId, int $questionId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId, $questionId)
        {
            return $this->testingPassService->openQuestion($attemptId, $questionId);
        });
    }

    /**
     * AJAX-действие переключения на другой вопрос.
     *
     * @param int $attemptId ID попытки.
     * @param int $currentQuestionId ID текущего вопроса.
     * @param int $newQuestionId ID нового вопроса.
     *
     * @return array
     */
    public function skipToQuestionAction(int $attemptId, int $currentQuestionId, int $newQuestionId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId, $currentQuestionId, $newQuestionId)
        {
            return $this->testingPassService->skipToQuestion($attemptId, $currentQuestionId, $newQuestionId);
        });
    }

    /**
     * AJAX-действие получения статусов всех вопросов для попытки.
     *
     * @param int $attemptId ID попытки.
     *
     * @return array
     */
    public function getQuestionStatusesAction(int $attemptId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId)
        {
            return $this->testingPassService->getQuestionStatuses($attemptId);
        });
    }

    /**
     * AJAX-действие досрочного завершения теста.
     *
     * @param int $attemptId ID попытки.
     *
     * @return array
     */
    public function finishTestEarlyAction(int $attemptId): array
    {
        return $this->executeAjaxAction(function() use ($attemptId)
        {
            return $this->testingPassService->finishTestEarly($attemptId);
        });
    }
}
