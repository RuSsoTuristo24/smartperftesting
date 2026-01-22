<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use SmartPerfTesting\Internal\Access\AccessChecker;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Service\Logger;
use SmartPerfTesting\Internal\Service\TestService;
use SmartPerfTesting\Internal\Service\TestListService;
use SmartPerfTesting\Internal\Helper\QuestionSortHelper;

/**
 * Сервис для управления вопросами теста (редактирование списка вопросов).
 *
 * Отвечает за:
 * - получение данных теста и списка вопросов;
 * - обновление сортировки вопросов;
 * - удаление вопросов.
 */
class TestingEditService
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
     * Получение данных теста и списка вопросов.
     *
     * @param int $testId ID теста
     *
     * @return Result Содержит массив ['test' => array, 'questions' => array] или ошибки
     */
    public function getTestDataAndQuestions(int $testId): Result
    {
        $result = new Result();

        Logger::log('testing_edit_getTestDataAndQuestions_start', [
            'test_id' => $testId,
            'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/testing_edit.log');

        if (!Loader::includeModule('smartperftesting'))
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Модуль smartperftesting не установлен';
            }
            Logger::log('testing_edit_module_not_installed', [
                'test_id' => $testId,
                'error_message' => $errorMessage,
            ], '/upload/smartperftesting/testing_edit.log');
            return $result->addError(new Error($errorMessage));
        }

        $isAdmin = $this->checkAdminPermissions();
        Logger::log('testing_edit_checkAdminPermissions_result', [
            'test_id' => $testId,
            'is_admin' => $isAdmin,
            'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
        ], '/upload/smartperftesting/testing_edit.log');

        if (!$isAdmin)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: admin only';
            }
            Logger::log('testing_edit_access_denied', [
                'test_id' => $testId,
                'error_message' => $errorMessage,
                'request_uri' => \Bitrix\Main\Context::getCurrent()->getRequest()->getRequestUri(),
            ], '/upload/smartperftesting/testing_edit.log');
            return $result->addError(new Error($errorMessage));
        }

        if ($testId <= 0)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_TEST_ID_NOT_SPECIFIED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Test ID not specified';
            }
            Logger::log('testing_edit_test_id_invalid', [
                'test_id' => $testId,
                'error_message' => $errorMessage,
            ], '/upload/smartperftesting/testing_edit.log');

            return $result->addError(new Error($errorMessage));
        }

        // Получаем данные теста через TestService (он проверяет права)
        $testResult = $this->testService->getTestData($testId);
        if (!$testResult->isSuccess())
        {
            Logger::log('testing_edit_test_not_found', [
                'test_id' => $testId,
                'errors' => array_map(function($error) {
                    return $error->getMessage();
                }, $testResult->getErrors()),
            ], '/upload/smartperftesting/testing_edit.log');

            return $result->addErrors($testResult->getErrors());
        }

        $test = $testResult->getData()['test'];

        $questions = QuestionTable::getList([
            'filter' => ['TEST_ID' => $testId],
            'order' => ['SORT' => 'ASC', 'ID' => 'ASC']
        ])->fetchAll();

        Logger::log('testing_edit_getTestDataAndQuestions_success', [
            'test_id' => $testId,
            'questions_count' => count($questions),
        ], '/upload/smartperftesting/testing_edit.log');

        return $result->setData([
            'test' => $test,
            'questions' => $questions,
        ]);
    }

    /**
     * Обновление сортировки вопросов.
     *
     * @param int $testId ID теста
     * @param array $questionIds Массив ID вопросов в новом порядке
     *
     * @return Result
     */
    public function updateQuestionSort(int $testId, array $questionIds): Result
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

        // Используем helper для обновления сортировки
        $sortResult = QuestionSortHelper::updateSort($testId, $questionIds);
        if (!$sortResult->isSuccess())
        {
            return $result->addErrors($sortResult->getErrors());
        }

        return $result;
    }

    /**
     * Удаление вопроса.
     *
     * @param int $questionId ID вопроса
     *
     * @return Result
     */
    public function deleteQuestion(int $questionId): Result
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

        // Получаем TEST_ID перед удалением для инвалидации кэша
        $question = QuestionTable::getById($questionId)->fetch();
        if (!$question)
        {
            return $result->addError(new Error('Вопрос не найден'));
        }
        $testId = $question['TEST_ID'];

        $deleteResult = QuestionTable::delete($questionId);
        if (!$deleteResult->isSuccess())
        {
            foreach ($deleteResult->getErrors() as $error)
            {
                $result->addError($error);
            }
            return $result;
        }

        // Инвалидируем кэш вопросов теста после удаления
        TestListService::invalidateTestQuestionsCache($testId);

        return $result;
    }

    /**
     * Переключение статуса "Обязательный" у вопроса.
     *
     * @param int $questionId ID вопроса
     * @param string $isRequired Новое значение ('Y' или 'N')
     *
     * @return Result
     */
    public function toggleQuestionRequired(int $questionId, string $isRequired): Result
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

        if ($questionId <= 0)
        {
            return $result->addError(new Error('Invalid question ID'));
        }

        $isRequired = ($isRequired === 'Y') ? 'Y' : 'N';

        $updateResult = QuestionTable::update($questionId, ['IS_REQUIRED' => $isRequired]);
        if (!$updateResult->isSuccess())
        {
            foreach ($updateResult->getErrors() as $error)
            {
                $result->addError($error);
            }
            return $result;
        }

        // Сбрасываем кэш структуры теста
        $question = QuestionTable::getById($questionId)->fetch();
        if ($question && $question['TEST_ID'])
        {
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cache->clean('test_structure_' . $question['TEST_ID'], '/smartperftesting/test_structure/');
        }

        return $result;
    }
}
