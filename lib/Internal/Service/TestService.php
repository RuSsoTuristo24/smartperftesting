<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Data\Cache;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\UserAnswerTable;
use SmartPerfTesting\Internal\Model\QuestionStatusTable;
use SmartPerfTesting\Internal\Model\UserTestQuotaTable;
use SmartPerfTesting\Internal\Model\QuotaResetLogTable;
use SmartPerfTesting\Internal\Access\AccessChecker;

class TestService
{
    /**
     * Проверка прав администратора.
     *
     * @return bool
     */
    private function checkAdminPermissions(): bool
    {
        return AccessChecker::isAdmin();
    }

    /**
     * Получает данные теста по ID без проверки прав.
     * Используется для внутренних проверок существования теста.
     *
     * @param int $testId ID теста
     *
     * @return Result Содержит массив 'test' с данными теста или ошибку, если тест не найден
     */
    public function getTestById(int $testId): Result
    {
        $result = new Result();

        if ($testId <= 0)
        {
            return $result->addError(new Error('Не указан ID теста'));
        }

        $test = TestTable::getById($testId)->fetch();
        if (!$test)
        {
            return $result->addError(new Error('Тест не найден'));
        }

        return $result->setData(['test' => $test]);
    }

    public function getTestData(int $testId): Result
    {
        $result = new Result();

        if (!Loader::includeModule('smartperftesting'))
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Модуль smartperftesting не установлен';
            }

            return $result->addError(new Error($errorMessage));
        }

        if (!$this->checkAdminPermissions())
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_TEST_EDIT_ADMIN_ONLY');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: admin only';
            }

            return $result->addError(new Error($errorMessage));
        }

        $test = [];

        // Режим редактирования
        if ($testId > 0)
        {
            $test = TestTable::getById($testId)->fetch();
            if (!$test)
            {
                return $result->addError(new Error('Тест не найден'));
            }
        }
        // Режим создания
        else
        {
            $test = [
                'ID' => 0,
                'NAME' => '',
                'DESCRIPTION' => '',
                'ACTIVE' => 'Y',
                'PASSING_SCORE' => 70,
                'DURATION' => 40,
                'ALLOWED_INCORRECT_ATTEMPTS' => 3,
                'UNLIMITED_FREE_ATTEMPTS' => 'N',
                'MAX_ATTEMPTS' => 0,
                'ALLOW_OVERDUE_WITH_PENALTY' => 'N',
                'SHOW_AI_COMMENTS' => 'N',
                'SHOW_AI_COMMENTS_IN_RESULTS' => 'N',
                'SHOW_USER_ANSWERS' => 'Y', // Добавлено по умолчанию
                'SAVE_ADMIN_AI_COMMENT' => 'N', // Добавлено по умолчанию
            ];
        }

        return $result->setData([
            'test' => $test,
            'isEdit' => $testId > 0,
        ]);
    }

    public function saveTest(array $testData): Result
    {
        $result = new Result();

        if (!Loader::includeModule('smartperftesting'))
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Модуль smartperftesting не установлен';
            }

            return $result->addError(new Error($errorMessage));
        }

        if (!$this->checkAdminPermissions())
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_TEST_EDIT_ADMIN_ONLY');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: admin only';
            }

            return $result->addError(new Error($errorMessage));
        }

        $testId = (int)$testData['ID'];

        $fields = [
            'NAME' => trim($testData['NAME']),
            'DESCRIPTION' => trim($testData['DESCRIPTION'] ?? ''),
            'ACTIVE' => ($testData['ACTIVE'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'PASSING_SCORE' => (int)($testData['PASSING_SCORE'] ?? 70),
            'DURATION' => (int)($testData['DURATION'] ?? 0),
            'ALLOWED_INCORRECT_ATTEMPTS' => (int)($testData['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3),
            'UNLIMITED_FREE_ATTEMPTS' => ($testData['UNLIMITED_FREE_ATTEMPTS'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'MAX_ATTEMPTS' => (int)($testData['MAX_ATTEMPTS'] ?? 0),
            'ALLOW_OVERDUE_WITH_PENALTY' => ($testData['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'SHOW_AI_COMMENTS' => ($testData['SHOW_AI_COMMENTS'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'SHOW_AI_COMMENTS_IN_RESULTS' => ($testData['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'SHOW_USER_ANSWERS' => ($testData['SHOW_USER_ANSWERS'] ?? 'Y') === 'Y' ? 'Y' : 'N',
            'SAVE_ADMIN_AI_COMMENT' => ($testData['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'QUESTIONS_LIMIT' => (int)($testData['QUESTIONS_LIMIT'] ?? 0),
            'RANDOMIZE_QUESTIONS' => ($testData['RANDOMIZE_QUESTIONS'] ?? 'N') === 'Y' ? 'Y' : 'N',
            'RANDOMIZE_OPTIONS' => ($testData['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y' ? 'Y' : 'N',
        ];

        // Валидация
        if (empty($fields['NAME']))
        {
            return $result->addError(new Error('Название теста обязательно'));
        }

        if ($fields['PASSING_SCORE'] < 0 || $fields['PASSING_SCORE'] > 100)
        {
            return $result->addError(new Error('Проходной балл должен быть от 0 до 100'));
        }

        if ($fields['ALLOWED_INCORRECT_ATTEMPTS'] < 0)
        {
            return $result->addError(new Error('Количество неправильных ответов не может быть отрицательным'));
        }

        if ($fields['MAX_ATTEMPTS'] < 0)
        {
            return $result->addError(new Error('Максимальное количество попыток не может быть отрицательным'));
        }

        // Создание или обновление теста
        if ($testId > 0)
        {
            $updateResult = TestTable::update($testId, $fields);
            if (!$updateResult->isSuccess())
            {
                return $result->addErrors($updateResult->getErrors());
            }
        }
        else
        {
            $fields['DATE_CREATE'] = new DateTime();
            $addResult = TestTable::add($fields);
            if (!$addResult->isSuccess())
            {
                return $result->addErrors($addResult->getErrors());
            }
            $testId = $addResult->getId();
        }

        // Инвалидируем кэш структуры теста и кэш вопросов после сохранения
        $this->clearTestStructureCache($testId);
        TestListService::invalidateTestQuestionsCache($testId);

        return $result->setData([
            'test_id' => $testId
        ]);
    }

    /**
     * Удаляет тест и все связанные с ним данные.
     *
     * @param int $testId ID теста
     *
     * @return Result
     */
    public function deleteTest(int $testId): Result
    {
        $result = new Result();

        // Проверка прав администратора
        if (!AccessChecker::isAdmin())
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED')));
        }

        if ($testId <= 0)
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_TEST_ID_INVALID')));
        }

        // Проверяем существование теста
        $test = TestTable::getById($testId)->fetch();
        if (!$test)
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND')));
        }

        try
        {
            // Удаляем связанные данные в правильном порядке (от зависимых к независимым)

            // 1. Получаем все попытки для данного теста (ID и externalUserId для инвалидации кэша)
            $attempts = AttemptTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['ID', 'EXTERNAL_USER_ID']
            ])->fetchAll();
            $attemptIds = array_column($attempts, 'ID');
            $externalUserIds = array_unique(array_column($attempts, 'EXTERNAL_USER_ID'));

            // 2. Удаляем статусы вопросов (связаны с попытками)
            if (!empty($attemptIds))
            {
                QuestionStatusTable::query()
                    ->setFilter(['@ATTEMPT_ID' => $attemptIds])
                    ->exec()
                    ->fetchAll();
                
                // Удаляем каждую запись через delete
                $questionStatuses = QuestionStatusTable::getList([
                    'filter' => ['@ATTEMPT_ID' => $attemptIds],
                    'select' => ['ID']
                ])->fetchAll();
                
                foreach ($questionStatuses as $status)
                {
                    QuestionStatusTable::delete($status['ID']);
                }
            }

            // 3. Удаляем ответы пользователей (связаны с попытками)
            if (!empty($attemptIds))
            {
                $userAnswers = UserAnswerTable::getList([
                    'filter' => ['@ATTEMPT_ID' => $attemptIds],
                    'select' => ['ID']
                ])->fetchAll();
                
                foreach ($userAnswers as $answer)
                {
                    UserAnswerTable::delete($answer['ID']);
                }
            }

            // 4. Удаляем попытки
            foreach ($attemptIds as $attemptId)
            {
                AttemptTable::delete($attemptId);
            }

            // 5. Удаляем квоты пользователей
            $quotas = UserTestQuotaTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['ID']
            ])->fetchAll();
            
            foreach ($quotas as $quota)
            {
                UserTestQuotaTable::delete($quota['ID']);
            }

            // 6. Удаляем логи сброса квот
            $resetLogs = QuotaResetLogTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['ID']
            ])->fetchAll();
            
            foreach ($resetLogs as $log)
            {
                QuotaResetLogTable::delete($log['ID']);
            }

            // 7. Получаем все ID вопросов для данного теста
            $questionIds = QuestionTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['ID']
            ])->fetchAll();
            $questionIds = array_column($questionIds, 'ID');

            // 8. Удаляем варианты ответов (связаны с вопросами)
            if (!empty($questionIds))
            {
                $options = OptionTable::getList([
                    'filter' => ['@QUESTION_ID' => $questionIds],
                    'select' => ['ID']
                ])->fetchAll();
                
                foreach ($options as $option)
                {
                    OptionTable::delete($option['ID']);
                }
            }

            // 9. Удаляем вопросы
            foreach ($questionIds as $questionId)
            {
                QuestionTable::delete($questionId);
            }

            // 10. Удаляем сам тест
            $deleteResult = TestTable::delete($testId);
            if (!$deleteResult->isSuccess())
            {
                return $result->addErrors($deleteResult->getErrors());
            }

            // Инвалидируем кэш структуры теста и кэш вопросов после удаления
            $this->clearTestStructureCache($testId);
            TestListService::invalidateTestQuestionsCache($testId);

            // Инвалидируем кэш статистики для всех затронутых пользователей
            foreach ($externalUserIds as $externalUserId)
            {
                TestListService::invalidateUserStatsCache($externalUserId);
            }

            return $result->setData([
                'success' => true,
                'message' => Loc::getMessage('SMART_PERF_TESTING_TEST_DELETED')
            ]);
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }

    /**
     * Очищает кэш структуры теста.
     *
     * @param int $testId ID теста.
     *
     * @return void
     */
    private function clearTestStructureCache(int $testId): void
    {
        if ($testId <= 0)
        {
            return;
        }

        $cache = Cache::createInstance();
        $cacheId = 'test_structure_' . $testId;
        $cacheDir = '/smartperftesting/test_structure/';
        $cache->clean($cacheId, $cacheDir);
    }
}
