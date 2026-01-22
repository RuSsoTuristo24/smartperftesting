<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Localization\Loc;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Access\AccessChecker;
use SmartPerfTesting\Internal\Helper\QuestionSortHelper;
use SmartPerfTesting\Internal\Service\TestService;
use SmartPerfTesting\Internal\Service\TestListService;

/**
 * Сервис для управления вопросами тестов.
 */
class QuestionService
{
    /**
     * Сервис для работы с тестами.
     *
     * @var TestService
     */
    private TestService $testService;

    /**
     * Конструктор.
     */
    public function __construct()
    {
        $this->testService = new TestService();
    }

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
     * Получает данные вопроса по его ID или подготавливает данные для создания нового вопроса.
     *
     * @param int $questionId ID вопроса (0 для создания нового).
     * @param int $testId ID теста, к которому относится вопрос (обязательно для создания нового).
     * @return Result Содержит массив 'question' с данными вопроса и 'options' с вариантами ответов.
     */
    public function getQuestionData(int $questionId, int $testId): Result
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
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: admin only';
            }

            return $result->addError(new Error($errorMessage));
        }

        $question = [];
        $options = [];

        // Режим редактирования
        if ($questionId > 0)
        {
            $question = QuestionTable::getById($questionId)->fetch();
            if (!$question)
            {
                return $result->addError(new Error('Вопрос не найден'));
            }

            // Загружаем варианты ответов для SINGLE/MULTI
            if ($question['TYPE'] === 'SINGLE' || $question['TYPE'] === 'MULTI')
            {
                $options = OptionTable::getList([
                    'filter' => ['QUESTION_ID' => $questionId],
                    'order' => ['SORT' => 'ASC', 'ID' => 'ASC']
                ])->fetchAll();
            }
        }
        // Режим создания
        else
        {
            if ($testId <= 0)
            {
                return $result->addError(new Error('Не указан ID теста'));
            }

            // Проверяем существование теста через TestService
            $testResult = $this->testService->getTestById($testId);
            if (!$testResult->isSuccess())
            {
                return $result->addErrors($testResult->getErrors());
            }

            $question = [
                'ID' => 0,
                'TEST_ID' => $testId,
                'TEXT' => '',
                'TYPE' => 'SINGLE',
                'IMAGE_ID' => null,
                'REFERENCE_ANSWER' => '',
                'VALIDATION_RULES' => '',
                'SORT' => 500,
                'POINTS' => 1,
            ];
            $options = [];
        }

        return $result->setData([
            'question' => $question,
            'options' => $options,
            'testId' => $questionId > 0 ? $question['TEST_ID'] : $testId,
        ]);
    }

    /**
     * Сохраняет вопрос и его варианты ответов.
     *
     * @param array $questionData Данные вопроса.
     * @param array $options Массив вариантов ответов.
     * @return Result Содержит ID сохраненного вопроса и теста.
     */
    public function saveQuestion(array $questionData, array $options = []): Result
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
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: admin only';
            }

            return $result->addError(new Error($errorMessage));
        }

        $questionId = (int)$questionData['ID'];
        $testId = (int)$questionData['TEST_ID'];

        $fields = [
            'TEST_ID' => $testId,
            'TEXT' => trim($questionData['TEXT']),
            'TYPE' => $questionData['TYPE'],
            'IMAGE_ID' => null, // Функционал изображений временно отключен
            'REFERENCE_ANSWER' => trim($questionData['REFERENCE_ANSWER'] ?? ''),
            'VALIDATION_RULES' => trim($questionData['VALIDATION_RULES'] ?? ''),
            'POINTS' => (int)($questionData['POINTS'] ?? 1),
            'SORT' => (int)($questionData['SORT'] ?? 500),
            'IS_REQUIRED' => ($questionData['IS_REQUIRED'] ?? 'N') === 'Y' ? 'Y' : 'N',
        ];

        // Создание или обновление вопроса
        if ($questionId > 0)
        {
            $updateResult = QuestionTable::update($questionId, $fields);
            if (!$updateResult->isSuccess())
            {
                return $result->addErrors($updateResult->getErrors());
            }
            
            // Инвалидируем кэш при обновлении вопроса
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cache->clean('test_structure_' . $testId, '/smartperftesting/test_structure/');
            // Инвалидируем кэш вопросов теста
            TestListService::invalidateTestQuestionsCache($testId);
        }
        else
        {
            // Используем helper для вычисления следующего SORT
            $fields['SORT'] = QuestionSortHelper::getNextSort($testId);
            $addResult = QuestionTable::add($fields);
            if (!$addResult->isSuccess())
            {
                return $result->addErrors($addResult->getErrors());
            }
            $questionId = $addResult->getId();
            
            // Инвалидируем кэш вопросов теста при создании нового вопроса
            TestListService::invalidateTestQuestionsCache($testId);
        }

        // Сохранение вариантов ответов для SINGLE/MULTI
        if ($questionData['TYPE'] === 'SINGLE' || $questionData['TYPE'] === 'MULTI')
        {
            // Удаляем старые варианты
            $oldOptions = OptionTable::getList([
                'filter' => ['QUESTION_ID' => $questionId],
                'select' => ['ID']
            ])->fetchAll();

            foreach ($oldOptions as $oldOption)
            {
                $deleteResult = OptionTable::delete($oldOption['ID']);
                if (!$deleteResult->isSuccess())
                {
                    return $result->addErrors($deleteResult->getErrors());
                }
            }

            // Добавляем новые варианты
            $sort = 100;
            foreach ($options as $option)
            {
                if (empty(trim($option['TEXT'])))
                {
                    continue;
                }

                $addOptionResult = OptionTable::add([
                    'QUESTION_ID' => $questionId,
                    'TEXT' => trim($option['TEXT']),
                    'IS_CORRECT' => ($option['IS_CORRECT'] ?? 'N') === 'Y' ? 'Y' : 'N',
                    'SORT' => $sort,
                ]);
                if (!$addOptionResult->isSuccess())
                {
                    return $result->addErrors($addOptionResult->getErrors());
                }
                $sort += 100;
            }
            
            // Инвалидируем кэш структуры теста при изменении вариантов
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cache->clean('test_structure_' . $testId, '/smartperftesting/test_structure/');
            // Инвалидируем кэш вопросов теста
            TestListService::invalidateTestQuestionsCache($testId);
        }

        return $result->setData([
            'question_id' => $questionId,
            'test_id' => $testId
        ]);
    }
}
