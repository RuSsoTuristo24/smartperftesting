<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Context;
use Bitrix\Main\Type\DateTime;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\UserAnswerTable;
use SmartPerfTesting\Internal\Model\QuestionStatusTable;
use SmartPerfTesting\Internal\Model\AuthCodeTable;
use SmartPerfTesting\Internal\Service\AiCheckService;
use SmartPerfTesting\Internal\Service\InstantCheckService;
use SmartPerfTesting\Internal\Service\MarkdownFormatter;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Service\QuotaService;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Data\Cache;
use SmartPerfTesting\Internal\Exception\TestPassException;
use SmartPerfTesting\Internal\Access\AccessChecker;

Loc::loadMessages(__FILE__);

/**
 * Сервис для управления логикой прохождения тестов пользователями.
 */
class TestingPassService
{
    /**
     * Проверяет, загружен ли модуль smartperftesting.
     *
     * @throws TestPassException Если модуль не установлен.
     * @return void
     */
    private function checkModuleLoaded(): void
    {
        if (!Loader::includeModule('smartperftesting')) {
            throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));
        }
    }

    /**
     * Проверяет, принадлежит ли попытка текущему пользователю из сессии.
     *
     * @param int $attemptId ID попытки.
     * @throws TestPassException Если попытка не найдена или не принадлежит текущему пользователю.
     * @return array Данные попытки.
     */
    private function validateAttemptAccess(int $attemptId): array
    {
        if ($attemptId <= 0)
        {
            throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_INVALID_ATTEMPT_ID'));
        }

        $attempt = AttemptTable::getById($attemptId)->fetch();
        if (!$attempt)
        {
            throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_ATTEMPT_NOT_FOUND'));
        }

        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $currentExternalUserId = AccessChecker::getExternalUserId();
        if ($attempt['EXTERNAL_USER_ID'] != $currentExternalUserId)
        {
            Logger::log('attempt_access_denied', [
                'attemptId' => $attemptId,
                'attempt_external_user_id' => $attempt['EXTERNAL_USER_ID'],
                'session_external_user_id' => $currentExternalUserId,
                'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            ], '/upload/smartperftesting/security.log');

            throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_ATTEMPT_ANOTHER_USER'));
        }

        return $attempt;
    }

    /**
     * Получает начальные данные для страницы прохождения теста.
     *
     * @param int $testId ID теста.
     * @return Result Содержит информацию о тесте, активных и завершенных попытках.
     * @throws TestPassException В случае отсутствия авторизации или не найденного теста.
     */
    public function getInitialData(int $testId): Result
    {

        $result = new Result();
        try
        {
            $this->checkModuleLoaded();

            $resultData = [];

            if ($testId <= 0)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND'));
            }

            // Получаем информацию о тесте
            $test = TestTable::getList([
                'filter' => ['ID' => $testId],
                'select' => [
                    'ID',
                    'NAME',
                    'DESCRIPTION',
                    'ACTIVE',
                    'PASSING_SCORE',
                    'DURATION',
                    'ALLOWED_INCORRECT_ATTEMPTS',
                    'UNLIMITED_FREE_ATTEMPTS',
                    'SHOW_AI_COMMENTS',
                    'SHOW_AI_COMMENTS_IN_RESULTS',
                    'SAVE_ADMIN_AI_COMMENT'
                ]
            ])->fetch();
            if (!$test || $test['ACTIVE'] !== 'Y')
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND'));
            }
            
            $resultData['TEST'] = $test;
            $resultData['CHECK_MODE'] = Option::get('smartperftesting', 'check_mode', 'batch');
            
            // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
            $externalUserId = AccessChecker::getExternalUserId();
            
            Logger::log('testing_pass_getInitialData', [
                'testId' => $testId,
                'externalUserId' => $externalUserId,
                'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            ], '/upload/smartperftesting/testing_pass_flow.log');

            $activeAttempts = AttemptTable::getList([
                'filter' => [
                    'TEST_ID' => $test['ID'],
                    'EXTERNAL_USER_ID' => $externalUserId, // Используем EXTERNAL_USER_ID
                    'STATUS' => 'IN_PROGRESS'
                ],
                'order' => ['DATE_START' => 'DESC'],
                'select' => ['ID', 'EXTERNAL_USER_ID', 'DATE_START']
            ])->fetchAll();

            if (!empty($activeAttempts)) {
                $resultData['ACTIVE_ATTEMPTS'] = $activeAttempts;
            }
            
            $lastFinishedAttempts = AttemptTable::getList([
                'filter' => [
                    'TEST_ID' => $test['ID'],
                    'EXTERNAL_USER_ID' => $externalUserId, // Используем EXTERNAL_USER_ID
                    '@STATUS' => ['COMPLETED', 'FAILED']
                ],
                'order' => ['DATE_FINISH' => 'DESC'],
                'select' => ['ID', 'EXTERNAL_USER_ID', 'DATE_FINISH', 'STATUS', 'SCORE', 'MAX_SCORE'],
                'limit' => 10
            ])->fetchAll();
            
            if (!empty($lastFinishedAttempts)) {
                $resultData['FINISHED_ATTEMPTS'] = $lastFinishedAttempts;
            }
        
            $result->setData($resultData);
        } catch (TestPassException $e) {
            Logger::log('testing_pass_getInitialData_error', [
                'testId' => $testId,
                'exception' => $e->getMessage(),
            ], '/upload/smartperftesting/testing_pass_flow.log');

            $result->addError(new Error($e->getMessage()));
        } catch (\Exception $e) {
            Logger::log('testing_pass_getInitialData_exception', [
                'testId' => $testId,
                'exception' => $e->getMessage(),
            ], '/upload/smartperftesting/testing_pass_flow.log');

            $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()));
        }
        return $result;
    }

    /**
     * Начинает новую попытку прохождения теста.
     *
     * @param int $testId ID теста.
     * @return Result Содержит ID новой попытки и данные первого вопроса.
     * @throws TestPassException В случае не найденного теста или ошибки сохранения попытки.
     */
    public function startTest(int $testId): Result
    {
        $result = new Result(); // Инициализируем Result объект
        try
        {
            $this->checkModuleLoaded();

            if ($testId <= 0)
            {
                 throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TEST_ID_NOT_SPECIFIED'));
            }

            // global $USER; // Удаляем
            // $userId = (int)$USER->GetID(); // Удаляем

            $test = TestTable::getList([
                'filter' => ['ID' => $testId],
                'select' => [
                    'DURATION',
                    'QUESTIONS_LIMIT',
                    'RANDOMIZE_QUESTIONS',
                    'RANDOMIZE_OPTIONS',
                    'ALLOWED_INCORRECT_ATTEMPTS',
                    'UNLIMITED_FREE_ATTEMPTS',
                    'SHOW_AI_COMMENTS',
                    'SHOW_AI_COMMENTS_IN_RESULTS',
                    'SAVE_ADMIN_AI_COMMENT',
                    'ALLOW_OVERDUE_WITH_PENALTY'
                ]
            ])->fetch();

            if (!$test)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND'));
            }

            $testDuration = (int)($test['DURATION'] ?? 0);
            $questionsLimit = (int)($test['QUESTIONS_LIMIT'] ?? 0);
            $randomizeQuestions = ($test['RANDOMIZE_QUESTIONS'] ?? 'N') === 'Y';
            $randomizeOptions = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';
            $allowedIncorrectAttempts = (int)($test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3);
            $unlimitedFreeAttempts = ($test['UNLIMITED_FREE_ATTEMPTS'] ?? 'N') === 'Y';
            $showAiComments = ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y' ? 'Y' : 'N';
            $showAiCommentsInResults = ($test['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'Y') === 'Y' ? 'Y' : 'N';
            $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';
            $allowOverdueWithPenalty = ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y';

            // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
            $externalUserId = AccessChecker::getExternalUserId();
            if ($externalUserId <= 0)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_USER_NOT_IDENTIFIED'));
            }

            // Проверяем квоту попыток
            $quotaService = new QuotaService();
            $quotaCheck = $quotaService->checkQuota($testId, $externalUserId);
            
            if (!$quotaCheck->isSuccess())
            {
                throw new TestPassException(implode(', ', $quotaCheck->getErrorMessages()));
            }
            
            $quotaData = $quotaCheck->getData();
            if (!$quotaData['can_start'])
            {
                throw new TestPassException($quotaData['message']);
            }

            $attemptData = [
                'TEST_ID' => $testId,
                'USER_ID' => 0, // Устанавливаем в 0, так как для внешнего пользователя не всегда есть USER_ID в Bitrix
                'DATE_START' => new DateTime(),
                'STATUS' => 'IN_PROGRESS',
                'SCORE' => 0,
                'MAX_SCORE' => 0,
                'EXTERNAL_USER_ID' => $externalUserId
            ];

            Logger::log('testing_pass_startTest_before_add', [
                'testId' => $testId,
                'externalUserId' => $attemptData['EXTERNAL_USER_ID'],
                'request_uri' => Context::getCurrent()->getRequest()->getRequestUri(),
            ], '/upload/smartperftesting/testing_pass_flow.log');
            
            $request = Context::getCurrent()->getRequest();
            $attemptData['IP_ADDRESS'] = $request->getRemoteAddress();
            
            $addResult = AttemptTable::add($attemptData);

            if (!$addResult->isSuccess()) {
                Logger::log('testing_pass_startTest_add_error', [
                    'testId' => $testId,
                    'externalUserId' => $attemptData['EXTERNAL_USER_ID'],
                    'errors' => $addResult->getErrorMessages(),
                ], '/upload/smartperftesting/testing_pass_flow.log');

                throw new TestPassException(implode(', ', $addResult->getErrorMessages()));
            }

            $attemptId = $addResult->getId();

            Logger::log('testing_pass_startTest_after_add', [
                'testId' => $testId,
                'externalUserId' => $attemptData['EXTERNAL_USER_ID'],
                'attemptId' => $attemptId,
            ], '/upload/smartperftesting/testing_pass_flow.log');

            // Инвалидируем кэш статистики пользователя
            TestListService::invalidateUserStatsCache($attemptData['EXTERNAL_USER_ID']);

            // Получить все вопросы теста с учётом обязательности
            $allQuestions = QuestionTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'order' => ['SORT' => 'ASC'],
                'select' => ['ID', 'IS_REQUIRED']
            ])->fetchAll();

            // Разделяем вопросы на обязательные и необязательные
            $requiredQuestions = [];
            $optionalQuestions = [];
            foreach ($allQuestions as $question)
            {
                if ($question['IS_REQUIRED'] === 'Y')
                {
                    $requiredQuestions[] = $question;
                }
                else
                {
                    $optionalQuestions[] = $question;
                }
            }

            // Формируем выборку вопросов для попытки
            $selectedQuestions = [];

            // Сначала добавляем ВСЕ обязательные вопросы
            $selectedQuestions = $requiredQuestions;

            // Затем добираем необязательные до лимита
            if ($questionsLimit > 0)
            {
                $remainingSlots = $questionsLimit - count($requiredQuestions);

                if ($remainingSlots > 0 && !empty($optionalQuestions))
                {
                    if ($remainingSlots >= count($optionalQuestions))
                    {
                        // Нужно больше чем есть — берём все
                        $selectedQuestions = array_merge($selectedQuestions, $optionalQuestions);
                    }
                    else
                    {
                        // Случайная выборка N вопросов из необязательных
                        $randomKeys = array_rand($optionalQuestions, $remainingSlots);
                        if (!is_array($randomKeys))
                        {
                            $randomKeys = [$randomKeys];
                        }
                        foreach ($randomKeys as $key)
                        {
                            $selectedQuestions[] = $optionalQuestions[$key];
                        }
                    }
                }
                // Если обязательных больше чем лимит — показываем все обязательные (лимит превышен)
            }
            else
            {
                // Лимит = 0 — показываем все вопросы
                $selectedQuestions = $allQuestions;
            }

            // Определить порядок вопросов
            if ($randomizeQuestions)
            {
                shuffle($selectedQuestions);
            }

            // Создать QuestionStatus с SORT_ORDER
            $firstQuestionId = null;
            foreach ($selectedQuestions as $sortOrder => $question)
            {
                $questionStatusData = [
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $question['ID'],
                    'STATUS' => $sortOrder === 0 ? 'IN_PROGRESS' : 'NOT_STARTED',
                    'ATTEMPTS_COUNT' => 0,
                    'SORT_ORDER' => $sortOrder + 1
                ];

                if ($sortOrder === 0)
                {
                    $questionStatusData['DATE_START'] = new DateTime();
                    $firstQuestionId = $question['ID'];
                }

                $statusAddResult = QuestionStatusTable::add($questionStatusData);
                if (!$statusAddResult->isSuccess())
                {
                    Logger::log('testing_pass_startTest_question_status_error', [
                        'attemptId' => $attemptId,
                        'questionId' => $question['ID'],
                        'errors' => $statusAddResult->getErrorMessages(),
                    ], '/upload/smartperftesting/testing_pass_flow.log');
                }
            }

            // Установить CURRENT_QUESTION_ID на первый вопрос
            if ($firstQuestionId)
            {
                AttemptTable::update($attemptId, [
                    'CURRENT_QUESTION_ID' => $firstQuestionId
                ]);
            }

            // Используем getNextAvailableQuestion, который учитывает SORT_ORDER и рандомизацию OPTIONS
            $firstQuestionResult = $this->getNextAvailableQuestion($attemptId, null);
            if (!$firstQuestionResult->isSuccess())
            {
                throw new TestPassException(implode(', ', $firstQuestionResult->getErrorMessages()));
            }
            $firstQuestion = $firstQuestionResult->getData()['question'];

            $data = [
                'attempt_id' => $attemptId,
                'date_start' => $attemptData['DATE_START']->format('Y-m-d H:i:s'),
                'date_start_ts' => $attemptData['DATE_START']->getTimestamp(),
                'test_duration' => $testDuration,
                'allowed_incorrect_attempts' => $allowedIncorrectAttempts,
                'unlimited_free_attempts' => $unlimitedFreeAttempts ? 'Y' : 'N',
                'show_ai_comments' => $showAiComments,
                'show_ai_comments_in_results' => $showAiCommentsInResults,
                'save_admin_ai_comment' => $saveAdminAiComment,
                'allow_overdue_with_penalty' => $allowOverdueWithPenalty ? 'Y' : 'N',
                'question' => $firstQuestion,
                'statuses' => $this->buildQuestionStatuses($attemptId),
            ];

            Logger::log('testing_pass_startTest_result', $data, '/upload/smartperftesting/testing_pass_flow.log');

            return $result->setData($data);
        }
        catch (TestPassException $e)
        {
            Logger::log('testing_pass_startTest_error', [
                'testId' => $testId,
                'exception' => $e->getMessage(),
            ], '/upload/smartperftesting/testing_pass_flow.log');

            $result->addError(new Error($e->getMessage()));
        }
        catch (\Exception $e)
        {
            Logger::log('testing_pass_startTest_exception', [
                'testId' => $testId,
                'exception' => $e->getMessage(),
            ], '/upload/smartperftesting/testing_pass_flow.log');

            $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()));
        }
        return $result;
    }

    /**
     * Сохраняет ответ пользователя на вопрос.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $answer Ответ пользователя.
     * @return Result Содержит следующий вопрос или информацию о завершении теста.
     * @throws TestPassException В случае не найденной попытки, вопроса, или истечения времени.
     */
    public function saveAnswer(int $attemptId, int $questionId, $answer): Result
    {
        $result = new Result(); // Инициализируем объект Result
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);

            $test = TestTable::getById($attempt['TEST_ID'])->fetch();
            $testDuration = (int)($test['DURATION'] ?? 0);
            $allowOverdueWithPenalty = ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y';

            if ($testDuration > 0)
            {
                $dateStart = $attempt['DATE_START']->getTimestamp();
                $dateEnd = $dateStart + ($testDuration * 60);
                $currentTime = (new DateTime())->getTimestamp();

                if ($currentTime > $dateEnd)
                {
                    if ($allowOverdueWithPenalty)
                    {
                        // Режим штрафов: помечаем попытку как просроченную, но продолжаем принимать ответы
                        if (($attempt['IS_OVERDUE'] ?? 'N') !== 'Y')
                        {
                            AttemptTable::update($attemptId, ['IS_OVERDUE' => 'Y']);
                        }
                    }
                    else
                    {
                        // Строгий режим: завершаем тест и выбрасываем ошибку
                        $this->finishTestByTimerInternal($attemptId); // Внутренний метод
                        throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED'));
                    }
                }
            }

            $answerData = [
                'ATTEMPT_ID' => $attemptId,
                'QUESTION_ID' => $questionId,
            ];

            $checkMode = Option::get('smartperftesting', 'check_mode', 'batch');
            
            $question = QuestionTable::getList([
                'filter' => ['ID' => $questionId],
                'select' => ['TYPE'],
                'limit' => 1
            ])->fetch();
            if (!$question)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_QUESTION_NOT_FOUND'));
            }
            
            if ($question)
            {
                $existing = UserAnswerTable::getList([
                    'filter' => ['ATTEMPT_ID' => $attemptId, 'QUESTION_ID' => $questionId]
                ])->fetch();
                
                if ($checkMode === 'instant' && $existing)
                {
                    // В режиме instant запись уже создана через checkInstantAction
                }
                else
                {
                    if ($question['TYPE'] === 'SINGLE')
                    {
                        $answerData['OPTION_ID'] = (int)$answer;
                        $option = OptionTable::getById((int)$answer)->fetch();
                        if ($option)
                        {
                            $answerData['IS_CORRECT'] = $option['IS_CORRECT'] === 'Y' ? 'Y' : 'N';
                        }
                        else
                        {
                            $answerData['IS_CORRECT'] = 'N';
                        }
                    }
                    elseif ($question['TYPE'] === 'MULTI')
                    {
                        $userSelectedOptions = is_array($answer) ? array_map('intval', $answer) : [];
                        
                        $correctOptions = OptionTable::getList([
                            'filter' => ['QUESTION_ID' => $questionId, 'IS_CORRECT' => 'Y'],
                            'select' => ['ID']
                        ])->fetchAll();
                        $correctOptionIds = array_column($correctOptions, 'ID');
                        
                        $isCorrect = (
                            count($userSelectedOptions) === count($correctOptionIds) &&
                            empty(array_diff($userSelectedOptions, $correctOptionIds))
                        ) ? 'Y' : 'N';
                        
                        $answerData['USER_TEXT'] = json_encode($userSelectedOptions);
                        $answerData['IS_CORRECT'] = $isCorrect;
                    }
                    else
                    {
                        $answerData['USER_TEXT'] = $answer;
                    }
                    
                    if ($existing)
                    {
                        $updateResult = UserAnswerTable::update($existing['ID'], $answerData);
                        if (!$updateResult->isSuccess())
                        {
                            throw new TestPassException(implode(', ', $updateResult->getErrorMessages()));
                        }
                    }
                    else
                    {
                        $addResult = UserAnswerTable::add($answerData);
                        if (!$addResult->isSuccess())
                        {
                            throw new TestPassException(implode(', ', $addResult->getErrorMessages()));
                        }
                    }
                }
            }
            
            // Обновить статус вопроса
            $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
            if ($questionStatus)
            {
                QuestionStatusTable::update($questionStatus['ID'], [
                    'STATUS' => 'ANSWERED',
                    'DATE_ANSWER' => new DateTime()
                ]);
            }
            
            // Найти следующий доступный вопрос (не отвеченный и не failed) ПОСЛЕ текущего
            $nextQuestion = $this->getNextAvailableQuestion($attemptId, $questionId);
            
            // Обновить CURRENT_QUESTION_ID на следующий вопрос
            if ($nextQuestion->isSuccess() && $nextQuestion->getData()['question'])
            {
                $nextQuestionId = $nextQuestion->getData()['question']['ID'];
                AttemptTable::update($attemptId, [
                    'CURRENT_QUESTION_ID' => $nextQuestionId
                ]);
                
                // Обновить статус следующего вопроса на IN_PROGRESS
                $nextQuestionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $nextQuestionId);
                if ($nextQuestionStatus)
                {
                    $statusUpdateData = ['STATUS' => 'IN_PROGRESS'];
                    if (!$nextQuestionStatus['DATE_START'])
                    {
                        $statusUpdateData['DATE_START'] = new DateTime();
                    }
                    QuestionStatusTable::update($nextQuestionStatus['ID'], $statusUpdateData);
                }
                else
                {
                    // Создать запись, если не существует
                    QuestionStatusTable::add([
                        'ATTEMPT_ID' => $attemptId,
                        'QUESTION_ID' => $nextQuestionId,
                        'STATUS' => 'IN_PROGRESS',
                        'DATE_START' => new DateTime(),
                        'ATTEMPTS_COUNT' => 0
                    ]);
                }
            }
            else
            {
                // Нет доступных вопросов - сбросить CURRENT_QUESTION_ID
                AttemptTable::update($attemptId, [
                    'CURRENT_QUESTION_ID' => null
                ]);
            }
            
            if (!$nextQuestion->isSuccess() || !$nextQuestion->getData()['question'])
            {
                $checkMode = Option::get('smartperftesting', 'check_mode', 'batch');
                
                if ($checkMode === 'batch')
                {
                    $updateResult = AttemptTable::update($attemptId, ['STATUS' => 'CHECKING_AI', 'DATE_FINISH' => new DateTime()]);
                    if (!$updateResult->isSuccess())
                    {
                        throw new TestPassException(implode(', ', $updateResult->getErrorMessages()));
                    }
                    AiCheckService::checkAttempt($attemptId); // Эту логику нужно вынести в агент или очередь
                    $finalizeResult = $this->calculateAndFinalizeAttempt($attemptId);
                    if (!$finalizeResult->isSuccess()) {
                        throw new TestPassException(implode(', ', $finalizeResult->getErrorMessages()));
                    }
                    return $finalizeResult;
                }
                else
                {
                    $finalizeResult = $this->calculateAndFinalizeAttempt($attemptId);
                    if (!$finalizeResult->isSuccess())
                    {
                        throw new TestPassException(implode(', ', $finalizeResult->getErrorMessages()));
                    }
                    return $finalizeResult;
                }
            }
            
            return $result->setData([
                'next_question' => $nextQuestion->getData()['question'],
                'is_finished' => false,
                'current_question_id' => $questionId,
            ]);
        }
        catch (TestPassException $e)
        {
            $result->addError(new Error($e->getMessage()));
        }
        catch (\Exception $e)
        {
            $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()));
        }
        return $result;
    }

    /**
     * Проверяет ответ пользователя в режиме мгновенной проверки.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $answer Ответ пользователя.
     * @return Result Содержит результат проверки (правильный/неправильный) и комментарий.
     * @throws TestPassException В случае не найденной попытки, теста, вопроса или ошибки сохранения.
     */
    public function checkInstant(int $attemptId, int $questionId, $answer): Result
    {
        $result = new Result(); // Инициализируем объект Result
        try
        {
            Loc::loadMessages(realpath(__DIR__ . '/../InstantCheckService.php'));
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
            $test = TestTable::getById($attempt['TEST_ID'])->fetch();
            if (!$test)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND'));
            }
            $showAiComments = ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y';
            $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';

            $question = QuestionTable::getList([
                'filter' => ['ID' => $questionId],
                'select' => ['TYPE'],
                'limit' => 1
            ])->fetch();
            if (!$question)
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_QUESTION_NOT_FOUND'));
            }
            
            $checkResult = ['is_correct' => false, 'comment' => '', 'admin_comment' => ''];
            $updateData = [
                'ATTEMPT_ID' => $attemptId,
                'QUESTION_ID' => $questionId,
            ];
            
            if ($question['TYPE'] === 'SINGLE')
            {
                $option = OptionTable::getById((int)$answer)->fetch();
                if ($option && $option['IS_CORRECT'] === 'Y')
                {
                    $checkResult['is_correct'] = true;
                    $checkResult['comment'] = Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_CORRECT');
                }
                else
                {
                    $checkResult['is_correct'] = false;
                    $checkResult['comment'] = Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_INCORRECT_SINGLE');
                }
                $updateData['OPTION_ID'] = (int)$answer;
                $updateData['IS_CORRECT'] = $checkResult['is_correct'] ? 'Y' : 'N';
                // Для SINGLE вопросов не записываем AI комментарии
            }
            elseif ($question['TYPE'] === 'MULTI')
            {
                $userSelectedOptions = is_array($answer) ? array_map('intval', $answer) : [];
                
                $correctOptions = OptionTable::getList([
                    'filter' => ['QUESTION_ID' => $questionId, 'IS_CORRECT' => 'Y'],
                    'select' => ['ID']
                ])->fetchAll();
                $correctOptionIds = array_column($correctOptions, 'ID');

                $isCorrect = (
                    count($userSelectedOptions) === count($correctOptionIds) &&
                    empty(array_diff($userSelectedOptions, $correctOptionIds))
                ) ? 'Y' : 'N';
                
                $checkResult['is_correct'] = ($isCorrect === 'Y');
                $checkResult['comment'] = ($isCorrect === 'Y') ? Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_CORRECT') : Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_INCORRECT_MULTI');

                $updateData['USER_TEXT'] = json_encode($userSelectedOptions);
                $updateData['IS_CORRECT'] = $isCorrect;
            }
            else
            {
                $aiCheckService = new InstantCheckService();
                $instantCheckResult = $aiCheckService->checkAnswer($questionId, $answer, $saveAdminAiComment); // Передаем флаг сюда
                if (!$instantCheckResult->isSuccess())
                {
                    throw new TestPassException(implode(', ', $instantCheckResult->getErrorMessages()));
                }
                $checkResult = $instantCheckResult->getData();
                $updateData['USER_TEXT'] = $answer;
                $updateData['IS_CORRECT'] = $checkResult['is_correct'] ? 'Y' : 'N';
                // Сохраняем AI комментарий только если включена опция SHOW_AI_COMMENTS
                if ($showAiComments)
                {
                    $updateData['AI_COMMENT'] = $checkResult['comment'];
                }
                if ($saveAdminAiComment)
                {
                    $updateData['ADMIN_AI_COMMENT'] = $checkResult['admin_comment'] ?? $checkResult['comment'];
                }
            }
            
            $existing = UserAnswerTable::getList([
                'filter' => ['ATTEMPT_ID' => $attemptId, 'QUESTION_ID' => $questionId]
            ])->fetch();
                
            if ($question['TYPE'] === 'MULTI')
            {
                $existingAnswers = UserAnswerTable::getList([
                    'filter' => ['ATTEMPT_ID' => $attemptId, 'QUESTION_ID' => $questionId],
                    'select' => ['ID']
                ])->fetchAll();
                foreach ($existingAnswers as $exAnswer)
                {
                    $deleteResult = UserAnswerTable::delete($exAnswer['ID']);
                    if (!$deleteResult->isSuccess())
                    {
                        throw new TestPassException(implode(', ', $deleteResult->getErrorMessages()));
                    }
                }
                $addResult = UserAnswerTable::add($updateData);
                if (!$addResult->isSuccess())
                {
                    throw new TestPassException(implode(', ', $addResult->getErrorMessages()));
                }
            }
            else
            {
                if ($existing)
                {
                    if ($checkResult['is_correct'] || $existing['IS_CORRECT'] !== 'Y' || $question['TYPE'] === 'FREE')
                    {
                        if ($saveAdminAiComment && isset($checkResult['admin_comment']))
                        {
                            $updateData['ADMIN_AI_COMMENT'] = $checkResult['admin_comment'];
                        }
                        // Логирование перед update
                        $f = fopen($_SERVER['DOCUMENT_ROOT'].'/upload/wlog_bobot_3.txt','ab');
                        fwrite($f, print_r(array(
                            "TestingPassService::checkInstant - update existing - updateData" => $updateData,
                        ),1)."\n==\n");
                        fclose($f);
                        $updateResult = UserAnswerTable::update($existing['ID'], $updateData);
                        if (!$updateResult->isSuccess()) {
                            throw new TestPassException(implode(', ', $updateResult->getErrorMessages()));
                        }
                    }
                } else {
                    if ($saveAdminAiComment && isset($checkResult['admin_comment'])) {
                        $updateData['ADMIN_AI_COMMENT'] = $checkResult['admin_comment'];
                    }
                    // Логирование перед add
                    $f = fopen($_SERVER['DOCUMENT_ROOT'].'/upload/wlog_bobot_3.txt','ab');
                    fwrite($f, print_r(array(
                        "TestingPassService::checkInstant - add new - updateData" => $updateData,
                    ),1)."\n==\n");
                    fclose($f);
                    $addResult = UserAnswerTable::add($updateData);
                    if (!$addResult->isSuccess()) {
                        throw new TestPassException(implode(', ', $addResult->getErrorMessages()));
                    }
                }
            }
            
            // Обновить статус вопроса и количество попыток
            $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
            
            if (!$questionStatus)
            {
                // Создать запись, если не существует
                $statusAddResult = QuestionStatusTable::add([
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $questionId,
                    'STATUS' => 'IN_PROGRESS',
                    'DATE_START' => new DateTime(),
                    'ATTEMPTS_COUNT' => 0
                ]);
                
                if ($statusAddResult->isSuccess())
                {
                    $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
                }
            }
            
            if ($questionStatus)
            {
                // Увеличить счетчик попыток
                $newAttemptsCount = $questionStatus['ATTEMPTS_COUNT'] + 1;
                
                // Настройки теста (ALLOWED_INCORRECT_ATTEMPTS) применяются только к FREE вопросам.
                // Для SINGLE и MULTI всегда допускается максимум одна попытка.
                $maxIncorrectAttempts = (int)($test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3);
                
                // Определить новый статус
                $newStatus = 'IN_PROGRESS';
                if ($checkResult['is_correct'])
                {
                    $newStatus = 'ANSWERED';
                }
                else
                {
                    $isAttemptsExhausted = false;
                    
                    if ($question['TYPE'] === 'FREE')
                    {
                        if ($maxIncorrectAttempts >= 0 && $newAttemptsCount > $maxIncorrectAttempts)
                        {
                            $isAttemptsExhausted = true;
                        }
                    }
                    elseif (in_array($question['TYPE'], ['SINGLE', 'MULTI'], true))
                    {
                        // Для SINGLE/MULTI достаточно одной неуспешной попытки, чтобы исчерпать лимит
                        if ($newAttemptsCount >= 1)
                        {
                            $isAttemptsExhausted = true;
                        }
                    }
                    
                    if ($isAttemptsExhausted)
                    {
                        $newStatus = 'FAILED';
                    }
                }
                
                // Обновить статус вопроса
                $statusUpdateData = [
                    'ATTEMPTS_COUNT' => $newAttemptsCount,
                    'STATUS' => $newStatus
                ];
                
                if ($newStatus !== 'IN_PROGRESS')
                {
                    $statusUpdateData['DATE_ANSWER'] = new DateTime();
                }
                
                QuestionStatusTable::update($questionStatus['ID'], $statusUpdateData);
            }
            
            // Обновить CURRENT_QUESTION_ID
            AttemptTable::update($attemptId, [
                'CURRENT_QUESTION_ID' => $questionId
            ]);
            
            // Получаем обновленные статусы всех вопросов для синхронизации на клиенте
            $statusesData = $this->buildQuestionStatuses($attemptId);
            
            // Формируем данные ответа для AJAX в зависимости от настроек теста
            $responseData = [
                'is_correct' => $checkResult['is_correct'],
                'attempts_count' => isset($newAttemptsCount) ? $newAttemptsCount : ($questionStatus ? ($questionStatus['ATTEMPTS_COUNT'] + 1) : 1),
                'statuses' => $statusesData // Возвращаем обновленные статусы всех вопросов
            ];

            // Опция 1: выводить комментарии AI при проверке (SHOW_AI_COMMENTS)
            // Если включена, отдаем комментарий; если нет — не передаем его в AJAX (но в БД он уже сохранен выше)
            $showAiComments = ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y';
            if ($showAiComments && !empty($checkResult['comment'])) {
                $responseData['comment'] = $checkResult['comment'];
            }

            // Опция 4: сохранять детальные комментарии AI для администратора (SAVE_ADMIN_AI_COMMENT)
            // В AJAX админский комментарий отдаем только админам и только если включено сохранение
            $isAdmin = AccessChecker::isAdmin();
            if ($isAdmin && $saveAdminAiComment && !empty($checkResult['admin_comment'])) {
                $responseData['admin_comment'] = $checkResult['admin_comment'];
            }

            $result->setData($responseData);
        } catch (TestPassException $e) {
            $result->addError(new Error($e->getMessage()));
        } catch (\Exception $e) {
            $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR') . ': ' . $e->getMessage()));
        }
        return $result;
    }

    /**
     * Пропускает вопрос и переходит к следующему.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @param mixed $lastAnswer Последний ответ пользователя (опционально).
     * @return Result Содержит следующий вопрос или информацию о завершении теста.
     */
    public function skipQuestion(int $attemptId, int $questionId, $lastAnswer = null): Result
    {
        $result = new Result(); // Инициализируем Result объект
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
        }
        catch (TestPassException $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }

        $test = TestTable::getById($attempt['TEST_ID'])->fetch();
        $testDuration = (int)($test['DURATION'] ?? 0);
        $allowOverdueWithPenalty = ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y';

        if ($testDuration > 0)
        {
            $dateStart = $attempt['DATE_START']->getTimestamp();
            $dateEnd = $dateStart + ($testDuration * 60);
            $currentTime = (new DateTime())->getTimestamp();

            if ($currentTime > $dateEnd)
            {
                if ($allowOverdueWithPenalty)
                {
                    if (($attempt['IS_OVERDUE'] ?? 'N') !== 'Y')
                    {
                        AttemptTable::update($attemptId, ['IS_OVERDUE' => 'Y']);
                    }
                    // В режиме штрафов продолжаем выполнение skipQuestion
                }
                else
                {
                    $this->finishTestByTimerInternal($attemptId); 
                    return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED')));
                }
            }
        }

        $question = QuestionTable::getList([
            'filter' => ['ID' => $questionId],
            'select' => ['TYPE'],
            'limit' => 1
        ])->fetch();
        if (!$question)
        {
            return $result->addError(new Error('Question not found'));
        }

        $existingAnswers = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId, 'QUESTION_ID' => $questionId],
            'select' => ['ID', 'AI_COMMENT', 'ADMIN_AI_COMMENT', 'USER_TEXT', 'OPTION_ID'],
            'order' => ['ID' => 'DESC'] // Получаем последний ответ первым
        ])->fetchAll();
        
        $existingAiComment = '';
        $existingAdminAiComment = ''; // Добавляем переменную для админского комментария
        $existingUserText = null; // Сохраняем USER_TEXT из последнего ответа
        $existingOptionId = null; // Сохраняем OPTION_ID из последнего ответа
        foreach ($existingAnswers as $exAnswer)
        {
            if (!empty($exAnswer['AI_COMMENT']))
            {
                $existingAiComment = $exAnswer['AI_COMMENT'];
            }
            if (!empty($exAnswer['ADMIN_AI_COMMENT'])) // Получаем существующий админский комментарий
            {
                $existingAdminAiComment = $exAnswer['ADMIN_AI_COMMENT'];
            }
            // Сохраняем USER_TEXT и OPTION_ID из последнего ответа (первого в отсортированном списке)
            if ($existingUserText === null && !empty($exAnswer['USER_TEXT']))
            {
                $existingUserText = $exAnswer['USER_TEXT'];
            }
            if ($existingOptionId === null && !empty($exAnswer['OPTION_ID']))
            {
                $existingOptionId = $exAnswer['OPTION_ID'];
            }
            UserAnswerTable::delete($exAnswer['ID']);
        }
        
        $answerData = [
            'ATTEMPT_ID' => $attemptId,
            'QUESTION_ID' => $questionId,
            'IS_CORRECT' => 'N',
        ];

        // Для FREE вопросов устанавливаем AI комментарии, для SINGLE и MULTI - нет
        $showAiComments = ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y';
        if ($question['TYPE'] === 'FREE' && $showAiComments)
        {
            $answerData['AI_COMMENT'] = $existingAiComment ?: Loc::getMessage('SMART_PERF_TESTING_QUESTION_SKIPPED');
        }

        $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';
        if ($question['TYPE'] === 'FREE')
        {
            if ($saveAdminAiComment)
            {
                $answerData['ADMIN_AI_COMMENT'] = $existingAdminAiComment ?: Loc::getMessage('SMART_PERF_TESTING_QUESTION_SKIPPED');
            }
            else
            {
                $answerData['ADMIN_AI_COMMENT'] = '';
            }
        }

        // Используем переданный lastAnswer, если он есть, иначе используем сохраненный из существующих ответов
        $actualLastAnswer = $lastAnswer;
        
        // Если lastAnswer не передан, но есть сохраненный ответ из БД, используем его
        if ($actualLastAnswer === null)
        {
            if ($question['TYPE'] === 'SINGLE' && $existingOptionId !== null)
            {
                $actualLastAnswer = $existingOptionId;
            }
            elseif ($question['TYPE'] === 'MULTI' && $existingUserText !== null)
            {
                // Для MULTI USER_TEXT содержит JSON-массив
                try
                {
                    $actualLastAnswer = json_decode($existingUserText, true);
                }
                catch (\Exception $e)
                {
                    $actualLastAnswer = null;
                }
            }
            elseif ($question['TYPE'] === 'FREE' && $existingUserText !== null)
            {
                $actualLastAnswer = $existingUserText;
            }
        }
        
        if ($actualLastAnswer !== null)
        {
            if ($question['TYPE'] === 'SINGLE')
            {
                $answerData['OPTION_ID'] = (int)$actualLastAnswer;
                // Для SINGLE вопросов не записываем AI комментарии
            }
            elseif ($question['TYPE'] === 'MULTI')
            {
                $answerData['USER_TEXT'] = json_encode(is_array($actualLastAnswer) ? array_map('intval', $actualLastAnswer) : []);
                if ($saveAdminAiComment)
                {
                    $answerData['ADMIN_AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_ANSWER_INCORRECT_SKIPPED'); // Или более специфичный админ коммент
                }
            }
            else // FREE
            {
                $answerData['USER_TEXT'] = $actualLastAnswer;
                if ($saveAdminAiComment)
                {
                    // Если есть существующий админский комментарий, используем его (не делаем повторную AI-проверку)
                    // Это значительно ускоряет skipQuestion, так как AI-проверка может занимать 3-4 секунды
                    if (!empty($existingAdminAiComment))
                    {
                        $answerData['ADMIN_AI_COMMENT'] = $existingAdminAiComment;
                    }
                    else
                    {
                        // Только если комментария нет, делаем AI-проверку
                        $aiCheckService = new InstantCheckService();
                        $checkResult = $aiCheckService->checkAnswer($question['ID'], $actualLastAnswer, $saveAdminAiComment)->getData();
                        $answerData['ADMIN_AI_COMMENT'] = $checkResult['admin_comment'] ?? $checkResult['comment'];
                    }
                }
            }
            
            // Для FREE вопросов обновляем AI комментарии, для SINGLE и MULTI - нет
            if ($question['TYPE'] === 'FREE' && !empty($actualLastAnswer) && empty($existingAiComment) && isset($answerData['AI_COMMENT']) && $answerData['AI_COMMENT'] === Loc::getMessage('SMART_PERF_TESTING_QUESTION_SKIPPED'))
            {
                 $answerData['AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_ANSWER_INCORRECT_SKIPPED');
                 if ($saveAdminAiComment && empty($existingAdminAiComment))
                 {
                    $answerData['ADMIN_AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_ANSWER_INCORRECT_SKIPPED');
                 }
            }
        }
        
        UserAnswerTable::add($answerData);
        
        // Определить статус вопроса: FAILED если попытки исчерпаны, иначе SKIPPED
        $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
        if ($questionStatus)
        {
            // Получить настройки теста для проверки количества попыток
            $allowedIncorrectAttempts = (int)($test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3);
            
            // Проверить, исчерпаны ли попытки
            $attemptsCount = (int)($questionStatus['ATTEMPTS_COUNT'] ?? 0);
            $isAttemptsExhausted = false;
            
            if ($question['TYPE'] === 'FREE')
            {
                if ($allowedIncorrectAttempts >= 0 && $attemptsCount > $allowedIncorrectAttempts)
                {
                    $isAttemptsExhausted = true;
                }
            }
            elseif (in_array($question['TYPE'], ['SINGLE', 'MULTI'], true))
            {
                // Если по SINGLE/MULTI уже была хотя бы одна попытка — считаем вопрос проваленным
                if ($attemptsCount >= 1)
                {
                    $isAttemptsExhausted = true;
                }
            }
            
            // Установить статус: FAILED если попытки исчерпаны, иначе SKIPPED
            $newStatus = $isAttemptsExhausted ? 'FAILED' : 'SKIPPED';
            
            QuestionStatusTable::update($questionStatus['ID'], [
                'STATUS' => $newStatus,
                'DATE_ANSWER' => new DateTime()
            ]);
        }
        
        // Найти следующий доступный вопрос после текущего
        $nextQuestionResult = $this->getNextAvailableQuestion($attemptId, $questionId);
        
        // Обновить CURRENT_QUESTION_ID на следующий вопрос
        if ($nextQuestionResult->isSuccess() && $nextQuestionResult->getData()['question'])
        {
            $nextQuestionId = $nextQuestionResult->getData()['question']['ID'];
            AttemptTable::update($attemptId, [
                'CURRENT_QUESTION_ID' => $nextQuestionId
            ]);
            
            // Обновить статус следующего вопроса на IN_PROGRESS
            $nextQuestionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $nextQuestionId);
            if ($nextQuestionStatus)
            {
                $statusUpdateData = ['STATUS' => 'IN_PROGRESS'];
                if (!$nextQuestionStatus['DATE_START'])
                {
                    $statusUpdateData['DATE_START'] = new DateTime();
                }
                QuestionStatusTable::update($nextQuestionStatus['ID'], $statusUpdateData);
            }
            else
            {
                // Создать запись, если не существует
                QuestionStatusTable::add([
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $nextQuestionId,
                    'STATUS' => 'IN_PROGRESS',
                    'DATE_START' => new DateTime(),
                    'ATTEMPTS_COUNT' => 0
                ]);
            }
        }
        else
        {
            // Нет доступных вопросов - сбросить CURRENT_QUESTION_ID
            AttemptTable::update($attemptId, [
                'CURRENT_QUESTION_ID' => null
            ]);
        }
        
        if (!$nextQuestionResult->isSuccess() || !$nextQuestionResult->getData()['question'])
        {
            return $this->calculateAndFinalizeAttempt($attemptId);
        }
        
        return $result->setData([
            'next_question' => $nextQuestionResult->getData()['question'],
            'is_finished' => false,
            'statuses' => $this->buildQuestionStatuses($attemptId),
        ]);
    }

    /**
     * Возобновляет прерванную попытку прохождения теста.
     *
     * @param int $attemptId ID попытки.
     * @return Result Содержит текущий вопрос или информацию о завершении теста (если время вышло).
     */
    public function resumeTest(int $attemptId): Result
    {
        $result = new Result(); // Инициализируем Result объект
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
            
            // Если тест уже завершен, вернуть результаты
            if ($attempt['STATUS'] !== 'IN_PROGRESS')
            {
                $detailedResults = $this->getDetailedResults($attemptId);
                $wasTimedOut = ($attempt['IS_OVERDUE'] ?? 'N') === 'Y';
                
                return $result->setData([
                    'is_finished' => true,
                    'was_timed_out' => $wasTimedOut,
                    'result' => [
                        'score' => $attempt['SCORE'],
                        'max_score' => $attempt['MAX_SCORE'],
                        'status' => $attempt['STATUS'],
                        'details' => $detailedResults,
                        'penalty_points' => 0 // Можно добавить расчет штрафов если нужно
                    ]
                ]);
            }
        }
        catch (TestPassException $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
        
            $test = TestTable::getList([
                'filter' => ['ID' => $attempt['TEST_ID']],
                'select' => [
                    'DURATION',
                    'ALLOWED_INCORRECT_ATTEMPTS',
                    'UNLIMITED_FREE_ATTEMPTS',
                    'SHOW_AI_COMMENTS',
                    'SHOW_AI_COMMENTS_IN_RESULTS',
                    'SAVE_ADMIN_AI_COMMENT',
                    'ALLOW_OVERDUE_WITH_PENALTY'
                ]
            ])->fetch();
        $testDuration = (int)($test['DURATION'] ?? 0);
        $allowOverdueWithPenalty = ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y';

        if ($testDuration > 0)
        {
            $dateStart = $attempt['DATE_START']->getTimestamp();
            $dateEnd = $dateStart + ($testDuration * 60);
            $currentTime = (new DateTime())->getTimestamp();

            if ($currentTime > $dateEnd)
            {
                if ($allowOverdueWithPenalty)
                {
                    if (($attempt['IS_OVERDUE'] ?? 'N') !== 'Y') {
                        AttemptTable::update($attemptId, ['IS_OVERDUE' => 'Y']);
                    }
                    // Не завершаем тест, продолжаем в режиме штрафов
                }
                else
                {
                    $this->finishTestByTimerInternal($attemptId);
                    $updatedAttempt = AttemptTable::getById($attemptId)->fetch();
                    $detailedResults = $this->getDetailedResults($attemptId);
                    
                    return $result->setData([
                        'is_finished' => true,
                        'was_timed_out' => true,
                        'result' => [
                            'score' => $updatedAttempt['SCORE'],
                            'max_score' => $updatedAttempt['MAX_SCORE'],
                            'status' => $updatedAttempt['STATUS'],
                            'details' => $detailedResults
                        ]
                    ]);
                }
            }
        }
        
        // Проверить CURRENT_QUESTION_ID
        $currentQuestionId = (int)($attempt['CURRENT_QUESTION_ID'] ?? 0);
        
        if ($currentQuestionId > 0)
        {
            $currentStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $currentQuestionId);
            
            if ($currentStatus && in_array($currentStatus['STATUS'], ['IN_PROGRESS', 'SKIPPED', 'ANSWERED', 'FAILED']))
            {
                // Вернуть текущий вопрос (включая уже отвеченные)
                $question = QuestionTable::getList([
                    'filter' => ['ID' => $currentQuestionId],
                    'select' => ['ID', 'TEXT', 'TYPE', 'IMAGE_ID', 'SORT', 'POINTS'],
                    'limit' => 1
                ])->fetch();
                if (!$question)
                {
                    return $result->addError(new Error('Question not found'));
                }
                
                $question['TEXT_HTML'] = MarkdownFormatter::format($question['TEXT']);
                
                if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
                {
                    $options = OptionTable::getList([
                        'filter' => ['QUESTION_ID' => $currentQuestionId],
                        'order' => ['SORT' => 'ASC'],
                        'select' => ['ID', 'TEXT', 'IS_CORRECT']
                    ])->fetchAll();
                    
                    // Рандомизация вариантов ответов если включена в тесте
                    $randomizeOptions = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';
                    if ($randomizeOptions && count($options) > 1)
                    {
                        shuffle($options);
                    }
                    
                    $question['OPTIONS'] = $options;
                }
                
                // Определяем, был ли ответ правильным
                $isCorrect = null;
                $isReadOnly = false;
                if (in_array($currentStatus['STATUS'], ['ANSWERED', 'FAILED'], true))
                {
                    $isCorrect = ($currentStatus['STATUS'] === 'ANSWERED') ? 'Y' : 'N';
                    $isReadOnly = true; // Для ANSWERED и FAILED вопрос доступен только для просмотра
                }
                
                // БЕЗОПАСНОСТЬ: Удаляем IS_CORRECT из вариантов перед отправкой на фронтенд
                // Но оставляем его в читаемом режиме (для уже отвеченных вопросов)
                if (isset($question['OPTIONS']) && !$isReadOnly)
                {
                    $question['OPTIONS'] = $this->stripCorrectAnswersFromOptions($question['OPTIONS']);
                }
                
                return $result->setData([
                    'is_finished' => false,
                    'date_start' => $attempt['DATE_START']->format('Y-m-d H:i:s'),
                    'date_start_ts' => $attempt['DATE_START']->getTimestamp(),
                    'test_duration' => $testDuration,
                    'allowed_incorrect_attempts' => (int)($test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3),
                    'show_ai_comments' => ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y' ? 'Y' : 'N',
                    'show_ai_comments_in_results' => ($test['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'Y') === 'Y' ? 'Y' : 'N',
                    'save_admin_ai_comment' => ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y' ? 'Y' : 'N',
                    'allow_overdue_with_penalty' => $allowOverdueWithPenalty ? 'Y' : 'N',
                    'question' => $question,
                    'attempts_count' => $currentStatus['ATTEMPTS_COUNT'],
                    'is_correct' => $isCorrect,
                    'is_read_only' => $isReadOnly,
                    'statuses' => $this->buildQuestionStatuses($attemptId),
                ]);
            }
        }
        
        // Если текущий вопрос завершен, найти следующий доступный вопрос
        $nextQuestionResult = $this->getNextAvailableQuestion($attemptId);
        
        if (!$nextQuestionResult->isSuccess() || !$nextQuestionResult->getData()['question'])
        {
            // Все вопросы отвечены - завершить тест
            $checkMode = Option::get('smartperftesting', 'check_mode', 'batch');
            
            if ($checkMode === 'batch')
            {
                AttemptTable::update($attemptId, ['STATUS' => 'CHECKING_AI', 'DATE_FINISH' => new DateTime()]);
                AiCheckService::checkAttempt($attemptId);
            }
            return $this->calculateAndFinalizeAttempt($attemptId);
        }
        
        $nextQuestion = $nextQuestionResult->getData()['question'];
        $nextQuestionId = $nextQuestion['ID'];
        
        // Обновить статус следующего вопроса на IN_PROGRESS
        $nextQuestionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $nextQuestionId);
        if ($nextQuestionStatus)
        {
            $statusUpdateData = ['STATUS' => 'IN_PROGRESS'];
            if (!$nextQuestionStatus['DATE_START'])
            {
                $statusUpdateData['DATE_START'] = new DateTime();
            }
            QuestionStatusTable::update($nextQuestionStatus['ID'], $statusUpdateData);
        }
        else
        {
            // Создать запись, если не существует
            QuestionStatusTable::add([
                'ATTEMPT_ID' => $attemptId,
                'QUESTION_ID' => $nextQuestionId,
                'STATUS' => 'IN_PROGRESS',
                'DATE_START' => new DateTime(),
                'ATTEMPTS_COUNT' => 0
            ]);
        }
        
        // Обновить CURRENT_QUESTION_ID
        AttemptTable::update($attemptId, [
            'CURRENT_QUESTION_ID' => $nextQuestionId
        ]);
        
        return $result->setData([
            'is_finished' => false,
            'date_start' => $attempt['DATE_START']->format('Y-m-d H:i:s'),
            'date_start_ts' => $attempt['DATE_START']->getTimestamp(),
            'test_duration' => $testDuration,
            'allowed_incorrect_attempts' => (int)($test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3),
            'show_ai_comments' => ($test['SHOW_AI_COMMENTS'] ?? 'Y') === 'Y' ? 'Y' : 'N',
            'show_ai_comments_in_results' => ($test['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'Y') === 'Y' ? 'Y' : 'N',
            'save_admin_ai_comment' => ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'allow_overdue_with_penalty' => $allowOverdueWithPenalty ? 'Y' : 'N',
            'question' => $nextQuestion,
            'attempts_count' => $nextQuestionStatus ? $nextQuestionStatus['ATTEMPTS_COUNT'] : 0,
            'statuses' => $this->buildQuestionStatuses($attemptId),
        ]);
    }

    /**
     * Завершает попытку тестирования по истечении времени.
     *
     * @param int $attemptId ID попытки.
     * @return Result Результат завершения теста.
     */
    public function finishTestByTimer(int $attemptId): Result
    {
        $result = new Result(); // Инициализируем Result объект
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
            
            if ($attempt['STATUS'] !== 'IN_PROGRESS')
            {
                throw new TestPassException(Loc::getMessage('SMART_PERF_TESTING_ATTEMPT_NOT_FOUND_OR_FINISHED_ANOTHER_USER'));
            }
        }
        catch (TestPassException $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }

        $finalizeResult = $this->finishTestByTimerInternal($attemptId); // Внутренний метод
        
        if (!$finalizeResult->isSuccess()) {
            return $finalizeResult;
        }

        $data = $finalizeResult->getData();
        $data['was_timed_out'] = true;

        return $result->setData($data);
    }

    /**
     * Внутренний метод для принудительного завершения теста по таймеру.
     *
     * @param int $attemptId ID попытки.
     * @return Result Результат завершения теста.
     */
    private function finishTestByTimerInternal(int $attemptId): Result
    {
        $result = new Result();

        $testId = AttemptTable::getById($attemptId)->fetch()['TEST_ID'];
        $test = TestTable::getById($testId)->fetch();
        $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';
        
        $allQuestions = QuestionTable::getList([
            'filter' => ['TEST_ID' => $testId],
            'select' => ['ID', 'POINTS', 'TYPE']
        ])->fetchAll();

        $answeredQuestionsDb = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => ['QUESTION_ID']
        ])->fetchAll();
        $answeredQuestionIds = array_column($answeredQuestionsDb, 'QUESTION_ID');
        
        $bulkInsertData = [];
        foreach ($allQuestions as $question)
        {
            if (!in_array($question['ID'], $answeredQuestionIds))
            {
                $data = [
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $question['ID'],
                    'IS_CORRECT' => 'N',
                    'USER_TEXT' => $question['TYPE'] === 'MULTI' ? json_encode([]) : null
                ];
                // Для FREE вопросов записываем AI комментарии, для SINGLE и MULTI - нет
                if ($question['TYPE'] === 'FREE')
                {
                    $data['AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED_QUESTION_UNANSWERED');
                    if ($saveAdminAiComment)
                    {
                        $data['ADMIN_AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED_QUESTION_UNANSWERED');
                    }
                }
                $bulkInsertData[] = $data;
            }
        }
        
        if (!empty($bulkInsertData))
        {
            UserAnswerTable::addMulti($bulkInsertData, true);
        }
        
        return $this->calculateAndFinalizeAttempt($attemptId);
    }

    /**
     * Вычисляет результаты и финализирует попытку прохождения теста.
     *
     * @param int $attemptId ID попытки.
     * @param string|null $forcedStatus Принудительный статус (COMPLETED, FAILED, CHECKING_AI).
     * @return Result Содержит окончательные результаты теста.
     */
    private function calculateAndFinalizeAttempt(int $attemptId, ?string $forcedStatus = null): Result
    {
        $result = new Result();

        $attempt = AttemptTable::getById($attemptId)->fetch();
        $test = TestTable::getById($attempt['TEST_ID'])->fetch();
        $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';
        
        // Получаем вопросы, выбранные для этой попытки (из QuestionStatus)
        $attemptQuestionStatuses = QuestionStatusTable::getAllByAttempt($attemptId);
        $attemptQuestionIds = array_column($attemptQuestionStatuses, 'QUESTION_ID');

        // Получаем данные только по вопросам попытки
        $allQuestions = [];
        if (!empty($attemptQuestionIds))
        {
            $allQuestions = QuestionTable::getList([
                'filter' => ['@ID' => $attemptQuestionIds],
                'select' => ['ID', 'POINTS', 'TYPE']
            ])->fetchAll();
        }

        $answeredQuestionsDb = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => ['QUESTION_ID']
        ])->fetchAll();
        $answeredQuestionIds = array_column($answeredQuestionsDb, 'QUESTION_ID');
        
        $bulkInsertData = [];
        foreach ($allQuestions as $question)
        {
            if (!in_array($question['ID'], $answeredQuestionIds))
            {
                $data = [
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $question['ID'],
                    'IS_CORRECT' => 'N',
                    'USER_TEXT' => $question['TYPE'] === 'MULTI' ? json_encode([]) : null
                ];
                // Для FREE вопросов записываем AI комментарии, для SINGLE и MULTI - нет
                if ($question['TYPE'] === 'FREE')
                {
                    $data['AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED_QUESTION_UNANSWERED');
                    if ($saveAdminAiComment)
                    {
                        $data['ADMIN_AI_COMMENT'] = Loc::getMessage('SMART_PERF_TESTING_TIME_EXPIRED_QUESTION_UNANSWERED');
                    }
                }
                $bulkInsertData[] = $data;
            }
        }
        
        if (!empty($bulkInsertData))
        {
            UserAnswerTable::addMulti($bulkInsertData, true);
        }

        $finalAnswers = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => [
                '*',
                'QUESTION_POINTS' => 'QUESTION.POINTS',
                'QUESTION_TYPE' => 'QUESTION.TYPE'
            ]
        ])->fetchAll();
        
        $score = 0;
        $maxScore = 0;
        foreach ($finalAnswers as $ans)
        {
            $maxScore += (int)$ans['QUESTION_POINTS'];
            if ($ans['IS_CORRECT'] === 'Y')
            {
                $score += (int)$ans['QUESTION_POINTS'];
            }
        }
        $passingScore = $test['PASSING_SCORE'] ?? 70;
        $allowOverdueWithPenalty = ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y';
        $penaltyPoints = 0;

        // Применяем штрафы за просрочку, если включен режим штрафов
        if ($allowOverdueWithPenalty && $test['DURATION'] > 0 && $attempt['DATE_START'] instanceof DateTime)
        {
            $dateStartTs = $attempt['DATE_START']->getTimestamp();
            $dateEndTs = $dateStartTs + ((int)$test['DURATION'] * 60);
            $finishTs = (new DateTime())->getTimestamp();

            if ($finishTs > $dateEndTs)
            {
                $overdueSeconds = $finishTs - $dateEndTs;
                // Минимум -1 балл за сам факт просрочки и далее -1 балл за каждые полные 10 минут после таймера
                $penaltyIntervals = 1 + (int)floor($overdueSeconds / (10 * 60));

                if ($penaltyIntervals > 0 && $score > 0)
                {
                    $penaltyPoints = min($score, $penaltyIntervals);
                    $score -= $penaltyPoints;
                    AttemptTable::update($attemptId, ['IS_OVERDUE' => 'Y']);
                }
            }
        }

        $finalStatus = $forcedStatus ?? (($score >= ($maxScore * $passingScore / 100)) ? 'COMPLETED' : 'FAILED');
        
        $updateResult = AttemptTable::update($attemptId, [
            'SCORE' => $score,
            'MAX_SCORE' => $maxScore,
            'STATUS' => $finalStatus,
            'DATE_FINISH' => new DateTime()
        ]);

        if (!$updateResult->isSuccess()) {
            return $result->addErrors($updateResult->getErrors());
        }

        // Инвалидируем кэш статистики пользователя после завершения попытки
        TestListService::invalidateUserStatsCache($attempt['EXTERNAL_USER_ID']);

        // Увеличиваем счётчик попыток после успешного завершения теста
        $quotaService = new QuotaService();
        $incrementResult = $quotaService->incrementAttempt($attempt['TEST_ID'], $attempt['EXTERNAL_USER_ID']);
        if (!$incrementResult->isSuccess())
        {
            Logger::log('quota_increment_error', [
                'attemptId' => $attemptId,
                'testId' => $attempt['TEST_ID'],
                'externalUserId' => $attempt['EXTERNAL_USER_ID'],
                'errors' => $incrementResult->getErrorMessages()
            ], '/upload/smartperftesting/quota.log');
        }
        
        $updatedAttempt = AttemptTable::getById($attemptId)->fetch();
        $detailedResults = $this->getDetailedResults($attemptId);
        
        return $result->setData([
            'next_question' => null,
            'is_finished' => true,
            'result' => [
                'score' => $updatedAttempt['SCORE'],
                'max_score' => $updatedAttempt['MAX_SCORE'],
                'status' => $updatedAttempt['STATUS'],
                'details' => $detailedResults,
                'save_admin_ai_comment' => $saveAdminAiComment,
                'penalty_points' => $penaltyPoints
            ]
        ]);
    }

    /**
     * Получает детальные результаты по попытке.
     *
     * @param int $attemptId ID попытки.
     * @return array Массив с детальными результатами ответов.
     */
    private function getDetailedResults(int $attemptId): array
    {
        $answers = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => [
                '*',
                'QUESTION_TEXT' => 'QUESTION.TEXT',
                'QUESTION_TYPE' => 'QUESTION.TYPE',
                'QUESTION_SORT' => 'QUESTION.SORT',
                'TEST_SAVE_ADMIN_AI_COMMENT' => 'ATTEMPT.TEST.SAVE_ADMIN_AI_COMMENT',
                'TEST_SHOW_AI_COMMENTS_IN_RESULTS' => 'ATTEMPT.TEST.SHOW_AI_COMMENTS_IN_RESULTS', // Добавлено
                'TEST_SHOW_USER_ANSWERS' => 'ATTEMPT.TEST.SHOW_USER_ANSWERS',
            ],
            'order' => ['QUESTION.SORT' => 'ASC', 'QUESTION_ID' => 'ASC']
        ])->fetchAll();
        
        $results = [];
        $isAdmin = AccessChecker::isAdmin();

        foreach ($answers as $answer) 
        {
            $userAnswer = '';

            // Определяем, есть ли фактический ответ пользователя
            $hasUserAnswer = false;
            if ($answer['QUESTION_TYPE'] === 'FREE') 
            {
                $userAnswer = (string)$answer['USER_TEXT'];
                $hasUserAnswer = trim($userAnswer) !== '';
            } 
            elseif ($answer['QUESTION_TYPE'] === 'SINGLE') 
            {
                if ($answer['OPTION_ID'] > 0)
                {
                    $option = OptionTable::getById($answer['OPTION_ID'])->fetch();
                    $userAnswer = $option ? $option['TEXT'] : Loc::getMessage('SMART_PERF_TESTING_REPORT_OPTION_NOT_FOUND');
                    $hasUserAnswer = (bool)$option;
                }
                else
                {
                    $userAnswer = Loc::getMessage('SMART_PERF_TESTING_REPORT_NOT_SELECTED');
                    $hasUserAnswer = false;
                }
            } 
            elseif ($answer['QUESTION_TYPE'] === 'MULTI') 
            {
                $selectedOptionIds = json_decode((string)$answer['USER_TEXT'], true); 
                if (!empty($selectedOptionIds) && is_array($selectedOptionIds))
                {
                    $selectedOptionTexts = [];
                    foreach ($selectedOptionIds as $optionId)
                    {
                        $option = OptionTable::getById($optionId)->fetch();
                        if ($option)
                        {
                            $selectedOptionTexts[] = $option['TEXT'];
                        }
                    }
                    $userAnswer = implode(PHP_EOL, $selectedOptionTexts);
                    $hasUserAnswer = count($selectedOptionTexts) > 0;
                }
                else
                {
                    $userAnswer = Loc::getMessage('SMART_PERF_TESTING_REPORT_NOT_SELECTED');
                    $hasUserAnswer = false;
                }
            }

            // Опция 3: показывать ответы пользователя в результатах (SHOW_USER_ANSWERS)
            // Для неадминов при выключенной опции подменяем текст в зависимости от того, был ли фактический ответ
            $showUserAnswers = ($answer['TEST_SHOW_USER_ANSWERS'] ?? 'Y') === 'Y';
            if (!$showUserAnswers && !$isAdmin) 
            {
                if ($hasUserAnswer)
                {
                    // Ответ был, но скрыт настройками
                    $userAnswer = Loc::getMessage('SMART_TEST_ANSWER_HIDDEN');
                }
                else
                {
                    // Ответ вообще не был дан (пропуск/таймаут)
                    $userAnswer = Loc::getMessage('SMART_TEST_ANSWER_NOT_PROVIDED');
                }
            }

            // Опция 2: выводить комментарии AI в результатах (SHOW_AI_COMMENTS_IN_RESULTS)
            $aiComment = $answer['AI_COMMENT'] ?? '';
            $showAiCommentsInResults = ($answer['TEST_SHOW_AI_COMMENTS_IN_RESULTS'] === 'Y');
            if ((!$showAiCommentsInResults) && !$isAdmin) 
            {
                $aiComment = '';
            }

            // Формируем базовую структуру результата
            $resultItem = [
                'question_text' => $this->shortenQuestionText($answer['QUESTION_TEXT']),
                'question_type' => $answer['QUESTION_TYPE'],
                'user_answer_text' => $userAnswer,
                'is_correct' => $answer['IS_CORRECT'] === 'Y',
            ];

            // ✅ Добавляем ai_comment и show_ai_comments_in_results ТОЛЬКО если опция включена или пользователь админ
            if ($showAiCommentsInResults || $isAdmin) 
            {
                $resultItem['ai_comment'] = $aiComment;
                $resultItem['show_ai_comments_in_results'] = $showAiCommentsInResults;
            }

            // ✅ Опция 4: детальные комментарии AI для администратора - добавляем поле ТОЛЬКО для админов
            if ($isAdmin && $answer['TEST_SAVE_ADMIN_AI_COMMENT'] === 'Y') 
            {
                $adminAiComment = $answer['ADMIN_AI_COMMENT'] ?? '';
                $resultItem['admin_ai_comment'] = $adminAiComment;
            }

            $results[] = $resultItem;
        }
        
        return $results;
    }
    
    /**
     * Сокращает текст вопроса для отображения.
     *
     * @param string $text Исходный текст вопроса.
     * @return string Сокращенный текст вопроса.
     */
    private function shortenQuestionText(string $text): string
    {
        if (empty($text)) {
            return '';
        }
        $text = preg_replace('/^#+\s*/', '', $text);
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $firstLine = trim($lines[0]);
        if (mb_strlen($firstLine) > 150)
        {
            $firstLine = mb_substr($firstLine, 0, 147) . '...';
        }
        return $firstLine;
    }

    /**
     * Получает следующий вопрос для теста.
     * Использует кэшированную структуру теста для оптимизации.
     *
     * @param int $testId ID теста.
     * @param array $excludeQuestionIds Массив ID вопросов, которые нужно исключить.
     * @return Result Содержит следующий вопрос или null, если вопросов больше нет.
     */
    private function getNextQuestion(int $testId, array $excludeQuestionIds = []): Result
    {
        $result = new Result();

        // Используем кэшированную структуру теста
        $questions = $this->getTestStructure($testId);
        
        // Фильтруем вопросы, исключая указанные ID
        $availableQuestions = [];
        foreach ($questions as $question)
        {
            if (empty($excludeQuestionIds) || !in_array($question['ID'], $excludeQuestionIds, true))
            {
                $availableQuestions[] = $question;
            }
        }
        
        // Берем первый доступный вопрос
        $question = !empty($availableQuestions) ? $availableQuestions[0] : null;
        
        if ($question)
        {
            // Копируем вопрос, чтобы не изменять кэшированную структуру
            $questionData = $question;
            $questionData['TEXT_HTML'] = MarkdownFormatter::format($questionData['TEXT']);
            
            // Варианты ответов уже есть в кэшированной структуре
            if (isset($questionData['OPTIONS']))
            {
                // Убеждаемся, что OPTIONS - это массив
                $questionData['OPTIONS'] = is_array($questionData['OPTIONS']) ? $questionData['OPTIONS'] : [];
            }
            
            return $result->setData(['question' => $questionData]);
        }

        return $result->setData(['question' => null]);
    }

    /**
     * Получает следующий доступный вопрос (NOT_STARTED, IN_PROGRESS, SKIPPED, но не ANSWERED и не FAILED).
     *
     * @param int $attemptId ID попытки.
     * @param int|null $afterQuestionId ID текущего вопроса (чтобы искать следующий после него).
     * @return Result Содержит следующий доступный вопрос или null, если все вопросы отвечены.
     */
    private function getNextAvailableQuestion(int $attemptId, ?int $afterQuestionId = null): Result
    {
        $result = new Result();

        $attempt = AttemptTable::getById($attemptId)->fetch();
        if (!$attempt)
        {
            return $result->addError(new Error('Attempt not found'));
        }

        $testId = $attempt['TEST_ID'];

        // Получаем настройку рандомизации вариантов из теста
        $test = TestTable::getList([
            'filter' => ['ID' => $testId],
            'select' => ['RANDOMIZE_OPTIONS']
        ])->fetch();
        $randomizeOptions = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';

        // Получить все статусы вопросов для этой попытки (отсортированы по SORT_ORDER)
        $allStatuses = QuestionStatusTable::getAllByAttempt($attemptId);

        // Строим карту: QUESTION_ID => статус со всеми данными (включая SORT_ORDER)
        $statusByQuestionId = [];
        foreach ($allStatuses as $status)
        {
            $statusByQuestionId[$status['QUESTION_ID']] = $status;
        }

        // Найти ID вопросов, которые недоступны (ANSWERED или FAILED)
        $unavailableQuestionIds = [];
        foreach ($allStatuses as $status)
        {
            if (in_array($status['STATUS'], ['ANSWERED', 'FAILED']))
            {
                $unavailableQuestionIds[] = $status['QUESTION_ID'];
            }
        }

        // Используем кэшированную структуру теста для получения данных вопросов
        $allQuestions = $this->getTestStructure($testId);

        // Строим карту: QUESTION_ID => данные вопроса
        $questionDataById = [];
        foreach ($allQuestions as $q)
        {
            $questionDataById[(int)$q['ID']] = $q;
        }

        // Найти SORT_ORDER текущего вопроса, чтобы искать следующий после него
        $currentSortOrder = 0;
        if ($afterQuestionId && isset($statusByQuestionId[$afterQuestionId]))
        {
            $currentSortOrder = (int)($statusByQuestionId[$afterQuestionId]['SORT_ORDER'] ?? 0);
        }

        // Строим список доступных вопросов с их SORT_ORDER
        // Порядок уже задан в $allStatuses (отсортирован по SORT_ORDER)
        $availableQuestions = [];
        foreach ($allStatuses as $status)
        {
            $questionId = (int)$status['QUESTION_ID'];
            if (!in_array($questionId, $unavailableQuestionIds, true))
            {
                if (isset($questionDataById[$questionId]))
                {
                    $qData = $questionDataById[$questionId];
                    $qData['SORT_ORDER'] = (int)$status['SORT_ORDER'];
                    $availableQuestions[] = $qData;
                }
            }
        }

        // Найти следующий доступный вопрос
        $question = null;
        if (!empty($availableQuestions))
        {
            // Если указан текущий вопрос, сначала ищем следующий после него
            if ($afterQuestionId && $currentSortOrder > 0)
            {
                foreach ($availableQuestions as $q)
                {
                    $qSortOrder = (int)($q['SORT_ORDER'] ?? 0);
                    if ($qSortOrder > $currentSortOrder)
                    {
                        $question = $q;
                        break;
                    }
                }
            }

            // Если не найден вопрос после текущего, берем первый из доступных
            if (!$question)
            {
                $question = $availableQuestions[0];
            }
        }

        if ($question)
        {
            // Копируем вопрос, чтобы не изменять кэшированную структуру
            $questionData = $question;
            $questionData['TEXT_HTML'] = MarkdownFormatter::format($questionData['TEXT']);

            // Варианты ответов уже есть в кэшированной структуре
            if (isset($questionData['OPTIONS']) && is_array($questionData['OPTIONS']))
            {
                // ВАЖНО: делаем копию массива, чтобы не изменять кэшированный!
                $questionData['OPTIONS'] = array_values($questionData['OPTIONS']);
                
                // Рандомизация вариантов ответов если включена
                if ($randomizeOptions && count($questionData['OPTIONS']) > 1)
                {
                    shuffle($questionData['OPTIONS']);
                }
                
                // БЕЗОПАСНОСТЬ: Удаляем IS_CORRECT из вариантов перед отправкой на фронтенд
                $questionData['OPTIONS'] = $this->stripCorrectAnswersFromOptions($questionData['OPTIONS']);
            }

            return $result->setData(['question' => $questionData]);
        }

        return $result->setData(['question' => $question]);
    }

    /**
     * Получает структуру теста (вопросы + варианты ответов) с кэшированием.
     *
     * @param int $testId ID теста.
     *
     * @return array Массив вопросов с вариантами ответов.
     */
    private function getTestStructure(int $testId): array
    {
        $cache = Cache::createInstance();
        $cacheId = 'test_structure_' . $testId;
        $cacheDir = '/smartperftesting/test_structure/';
        // Время жизни кэша: 1 месяц (2592000 секунд)
        $cacheTtl = 2592000;
        
        if ($cache->startDataCache($cacheTtl, $cacheId, $cacheDir))
        {
            // Получаем все вопросы одним запросом
            $questions = QuestionTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
                'select' => ['ID', 'TEXT', 'TYPE', 'IMAGE_ID', 'SORT', 'POINTS', 'IS_REQUIRED']
            ])->fetchAll();
            
            // Получаем ID вопросов, которые требуют вариантов ответов (SINGLE/MULTI)
            $questionIdsWithOptions = [];
            foreach ($questions as $question)
            {
                if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
                {
                    $questionIdsWithOptions[] = $question['ID'];
                }
            }
            
            // Получаем все варианты ответов для всех вопросов одним запросом
            $allOptions = [];
            if (!empty($questionIdsWithOptions))
            {
                $allOptions = OptionTable::getList([
                    'filter' => ['@QUESTION_ID' => $questionIdsWithOptions],
                    'order' => ['QUESTION_ID' => 'ASC', 'SORT' => 'ASC'],
                    'select' => ['ID', 'QUESTION_ID', 'TEXT', 'IS_CORRECT']
                ])->fetchAll();
            }
            
            // Группируем варианты ответов по QUESTION_ID
            $optionsByQuestionId = [];
            foreach ($allOptions as $option)
            {
                $questionId = (int)$option['QUESTION_ID'];
                if (!isset($optionsByQuestionId[$questionId]))
                {
                    $optionsByQuestionId[$questionId] = [];
                }
                $optionsByQuestionId[$questionId][] = [
                    'ID' => $option['ID'],
                    'TEXT' => $option['TEXT'],
                    'IS_CORRECT' => $option['IS_CORRECT']
                ];
            }
            
            // Присваиваем варианты ответов каждому вопросу
            foreach ($questions as &$question)
            {
                if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
                {
                    $questionId = (int)$question['ID'];
                    $question['OPTIONS'] = $optionsByQuestionId[$questionId] ?? [];
                }
            }
            unset($question);
            
            $cache->endDataCache([
                'questions' => $questions
            ]);
        }
        else
        {
            $vars = $cache->getVars();
            $questions = $vars['questions'];
        }
        
        return $questions;
    }

    /**
     * Получает все завершенные попытки пользователя по всем тестам.
     *
     * @param int $externalUserId ID внешнего пользователя.
     *
     * @return Result Содержит массив попыток пользователя.
     */
    public function getUsersAllAttempts(int $externalUserId): Result
    {
        $result = new Result();

        $this->checkModuleLoaded();

        if ($externalUserId <= 0)
        {
            $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED')));

            return $result;
        }

        $attempts = [];
        $dbAttempts = AttemptTable::getList([
            'filter' => [
                'EXTERNAL_USER_ID' => $externalUserId,
                '!STATUS' => ['IN_PROGRESS'],
            ],
            'select' => [
                'ID', 'TEST_ID', 'STATUS', 'SCORE', 'MAX_SCORE', 'DATE_START', 'DATE_END',
                'TEST_NAME' => 'TEST.NAME',
                'TEST_DESCRIPTION' => 'TEST.DESCRIPTION',
            ],
            'order' => ['DATE_START' => 'DESC'],
        ]);

        while ($attempt = $dbAttempts->fetch())
        {
            $attempts[] = [
                'ID' => $attempt['ID'],
                'TEST_ID' => $attempt['TEST_ID'],
                'TEST_NAME' => htmlspecialcharsbx($attempt['TEST_NAME']),
                'TEST_DESCRIPTION' => htmlspecialcharsbx($attempt['TEST_DESCRIPTION']),
                'STATUS' => $attempt['STATUS'],
                'SCORE' => (int)$attempt['SCORE'],
                'MAX_SCORE' => (int)$attempt['MAX_SCORE'],
                'DATE_START' => $attempt['DATE_START']->format(Context::getCurrent()->getCulture()->getDateTimeFormat()),
                'DATE_END' => $attempt['DATE_END'] ? $attempt['DATE_END']->format(Context::getCurrent()->getCulture()->getDateTimeFormat()) : null,
                'IS_COMPLETED' => $attempt['STATUS'] === 'COMPLETED',
            ];
        }

        return $result->setData(['attempts' => $attempts]);
    }

    /**
     * Открывает вопрос для ответа.
     *
     * @param int $attemptId ID попытки.
     * @param int $questionId ID вопроса.
     * @return Result Содержит данные вопроса и количество попыток.
     */
    public function openQuestion(int $attemptId, int $questionId): Result
    {
        $result = new Result();
        
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
            
            if ($attempt['STATUS'] !== 'IN_PROGRESS')
            {
                return $result->addError(new Error('Attempt not found or finished'));
            }
            
            // Перед открытием нового вопроса сбросить все остальные вопросы со статусом IN_PROGRESS на SKIPPED
            // Это гарантирует, что только один вопрос будет в статусе IN_PROGRESS в любой момент времени
            $otherInProgressQuestions = QuestionStatusTable::getList([
                'filter' => [
                    'ATTEMPT_ID' => $attemptId,
                    'STATUS' => 'IN_PROGRESS',
                    '!QUESTION_ID' => $questionId // Исключаем текущий вопрос
                ],
                'select' => ['ID']
            ])->fetchAll();
            
            foreach ($otherInProgressQuestions as $otherQuestion)
            {
                QuestionStatusTable::update($otherQuestion['ID'], [
                    'STATUS' => 'SKIPPED'
                ]);
            }
            
            $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
            
            // Если вопрос уже отвечен или провален, разрешаем только просмотр (не редактирование)
            $isReadOnly = false;
            if ($questionStatus && in_array($questionStatus['STATUS'], ['FAILED', 'ANSWERED']))
            {
                $isReadOnly = true;
                // Не возвращаем ошибку - разрешаем просмотр
            }
            
            if (!$questionStatus)
            {
                // Создать запись
                $statusAddResult = QuestionStatusTable::add([
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $questionId,
                    'STATUS' => 'IN_PROGRESS',
                    'DATE_START' => new DateTime(),
                    'ATTEMPTS_COUNT' => 0
                ]);
                
                if (!$statusAddResult->isSuccess())
                {
                    return $result->addError(new Error('Failed to create question status'));
                }
                
                $questionStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $questionId);
            }
            else
            {
                // Обновить статус только если вопрос доступен для ответа (не FAILED и не ANSWERED)
                if (!$isReadOnly)
                {
                    $updateData = ['STATUS' => 'IN_PROGRESS'];
                    if (!$questionStatus['DATE_START'])
                    {
                        $updateData['DATE_START'] = new DateTime();
                    }
                    
                    QuestionStatusTable::update($questionStatus['ID'], $updateData);
                }
            }
            
            // Обновить текущий вопрос
            AttemptTable::update($attemptId, [
                'CURRENT_QUESTION_ID' => $questionId
            ]);
            
            // Получить данные вопроса
            $question = QuestionTable::getList([
                'filter' => ['ID' => $questionId],
                'select' => ['ID', 'TEXT', 'TYPE', 'IMAGE_ID', 'SORT', 'POINTS'],
                'limit' => 1
            ])->fetch();
            if (!$question)
            {
                return $result->addError(new Error('Question not found'));
            }
            
            $question['TEXT_HTML'] = MarkdownFormatter::format($question['TEXT']);
            
            if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
            {
                $options = OptionTable::getList([
                    'filter' => ['QUESTION_ID' => $questionId],
                    'order' => ['SORT' => 'ASC'],
                    'select' => ['ID', 'TEXT', 'IS_CORRECT']
                ])->fetchAll();
                
                // Рандомизация вариантов ответов если включена в тесте
                $test = TestTable::getList([
                    'filter' => ['ID' => $attempt['TEST_ID']],
                    'select' => ['RANDOMIZE_OPTIONS']
                ])->fetch();
                $randomizeOptions = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';
                
                if ($randomizeOptions && count($options) > 1)
                {
                    shuffle($options);
                }
                
                // БЕЗОПАСНОСТЬ: Удаляем IS_CORRECT из вариантов перед отправкой на фронтенд
                // Но оставляем его в читаемом режиме (для уже отвеченных вопросов)
                if (!$isReadOnly)
                {
                    $options = $this->stripCorrectAnswersFromOptions($options);
                }
                
                $question['OPTIONS'] = $options;
            }
            
            // Получить последний ответ (если есть)
            // Сортируем по ID DESC, чтобы получить самый последний ответ
            $lastAnswer = UserAnswerTable::getList([
                'filter' => ['ATTEMPT_ID' => $attemptId, 'QUESTION_ID' => $questionId],
                'order' => ['ID' => 'DESC'],
                'limit' => 1
            ])->fetch();

            // Определяем, был ли ответ правильным, на основе статуса вопроса
            // ANSWERED  → ответ верный
            // FAILED   → ответ неверный (попытки исчерпаны)
            // Для остальных статусов оставляем null, чтобы на фронтенде не показывать фразу
            $isCorrect = null;
            if ($questionStatus && in_array($questionStatus['STATUS'], ['ANSWERED', 'FAILED'], true))
            {
                $isCorrect = ($questionStatus['STATUS'] === 'ANSWERED') ? 'Y' : 'N';
            }
            
            return $result->setData([
                'question' => $question,
                'attempts_count' => $questionStatus ? ($questionStatus['ATTEMPTS_COUNT'] ?? 0) : 0,
                'last_answer' => $lastAnswer ? [
                    'option_id' => $lastAnswer['OPTION_ID'],
                    'user_text' => $lastAnswer['USER_TEXT']
                ] : null,
                'is_read_only' => $isReadOnly,
                'is_correct' => $isCorrect,
                'statuses' => $this->buildQuestionStatuses($attemptId),
            ]);
            
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }

    /**
     * Переключается на другой вопрос, помечая текущий как пропущенный.
     *
     * @param int $attemptId ID попытки.
     * @param int $currentQuestionId ID текущего вопроса.
     * @param int $newQuestionId ID нового вопроса.
     * @return Result Содержит данные нового вопроса.
     */
    public function skipToQuestion(int $attemptId, int $currentQuestionId, int $newQuestionId): Result
    {
        $result = new Result();
        
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $this->validateAttemptAccess($attemptId);
            
            // Пометить текущий вопрос как пропущенный
            if ($currentQuestionId > 0)
            {
                $currentStatus = QuestionStatusTable::getByAttemptAndQuestion($attemptId, $currentQuestionId);
                if ($currentStatus && $currentStatus['STATUS'] === 'IN_PROGRESS')
                {
                    QuestionStatusTable::update($currentStatus['ID'], [
                        'STATUS' => 'SKIPPED'
                    ]);
                }
            }
            
            // Открыть новый вопрос
            return $this->openQuestion($attemptId, $newQuestionId);
            
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }

    /**
     * Получает все статусы вопросов для попытки.
     *
     * @param int $attemptId ID попытки.
     * @return Result Содержит массив статусов вопросов.
     */
    public function getQuestionStatuses(int $attemptId): Result
    {
        $result = new Result();
        
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $this->validateAttemptAccess($attemptId);
            
            $statusesData = $this->buildQuestionStatuses($attemptId);
            
            return $result->setData(['statuses' => $statusesData]);
            
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }

    /**
     * Строит массив статусов вопросов для попытки.
     *
     * @param int $attemptId ID попытки.
     *
     * @return array
     */
    private function buildQuestionStatuses(int $attemptId): array
    {
        $statuses = QuestionStatusTable::getAllByAttempt($attemptId);
        $statusesData = [];
        
        foreach ($statuses as $status)
        {
            $answer = UserAnswerTable::getList([
                'filter' => [
                    'ATTEMPT_ID' => $attemptId,
                    'QUESTION_ID' => $status['QUESTION_ID']
                ],
                'limit' => 1
            ])->fetch();
            
            $displayStatus = 'NOT_STARTED';
            if ($status['STATUS'] === 'IN_PROGRESS')
            {
                $displayStatus = 'IN_PROGRESS';
            }
            else if ($status['STATUS'] === 'SKIPPED')
            {
                $displayStatus = 'SKIPPED';
            }
            else if ($status['STATUS'] === 'ANSWERED')
            {
                $displayStatus = $answer && $answer['IS_CORRECT'] === 'Y'
                    ? 'ANSWERED_CORRECT'
                    : 'ANSWERED_INCORRECT';
            }
            else if ($status['STATUS'] === 'FAILED')
            {
                $displayStatus = 'FAILED';
            }
            
            $statusesData[] = [
                'question_id' => $status['QUESTION_ID'],
                'status' => $displayStatus,
                'attempts_count' => $status['ATTEMPTS_COUNT'],
                'can_answer' => in_array($displayStatus, ['NOT_STARTED', 'IN_PROGRESS', 'SKIPPED'], true),
                'can_view' => in_array($displayStatus, ['ANSWERED_CORRECT', 'ANSWERED_INCORRECT', 'FAILED'], true),
            ];
        }
        
        return $statusesData;
    }

    /**
     * Завершает тест досрочно.
     *
     * @param int $attemptId ID попытки.
     * @return Result Содержит результаты теста.
     */
    public function finishTestEarly(int $attemptId): Result
    {
        $result = new Result();
        
        try
        {
            $this->checkModuleLoaded();
            
            // Проверяем доступ к попытке
            $attempt = $this->validateAttemptAccess($attemptId);
            
            if ($attempt['STATUS'] !== 'IN_PROGRESS')
            {
                return $result->addError(new Error('Attempt not found or finished'));
            }
            
            // Получить все статусы вопросов
            $allStatuses = QuestionStatusTable::getAllByAttempt($attemptId);
            
            foreach ($allStatuses as $status)
            {
                if (in_array($status['STATUS'], ['NOT_STARTED', 'IN_PROGRESS', 'SKIPPED']))
                {
                    // Пометить как неверные
                    QuestionStatusTable::update($status['ID'], [
                        'STATUS' => 'FAILED',
                        'DATE_ANSWER' => new DateTime()
                    ]);
                    
                    // Создать запись в user_answer с IS_CORRECT = 'N'
                    $existingAnswer = UserAnswerTable::getList([
                        'filter' => [
                            'ATTEMPT_ID' => $attemptId,
                            'QUESTION_ID' => $status['QUESTION_ID']
                        ],
                        'limit' => 1
                    ])->fetch();
                    
                    if (!$existingAnswer)
                    {
                        UserAnswerTable::add([
                            'ATTEMPT_ID' => $attemptId,
                            'QUESTION_ID' => $status['QUESTION_ID'],
                            'IS_CORRECT' => 'N'
                        ]);
                    }
                }
            }
            
            // Подсчитать баллы и завершить тест
            return $this->calculateAndFinalizeAttempt($attemptId);
            
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }

    /**
     * Удаляет поле IS_CORRECT из вариантов ответов перед отправкой на фронтенд.
     * Это необходимо для безопасности, чтобы пользователи не видели правильные ответы в браузерной консоли.
     *
     * @param array $options Варианты ответов с полем IS_CORRECT
     * @return array Варианты ответов без поля IS_CORRECT
     */
    private function stripCorrectAnswersFromOptions(array $options): array
    {
        $cleanedOptions = [];
        foreach ($options as $option)
        {
            $cleanedOption = [
                'ID' => $option['ID'],
                'TEXT' => $option['TEXT']
            ];
            $cleanedOptions[] = $cleanedOption;
        }
        return $cleanedOptions;
    }
}
