<?php
// Простейший интеграционный тест для компонента smartperftesting:question.list.
// Ожидается запуск под админ-пользователем.
//
// Пример URL:
//   /local/modules/smartperftesting/dev/test_TestingEditComponent.php

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Service\TestService;

// Подключаем класс компонента напрямую (используется и при встраиваемом запуске)
require_once $_SERVER['DOCUMENT_ROOT']
    . '/local/modules/smartperftesting/install/components/smartperftesting/question.list/class.php';

/**
 * Бросает исключение, если условие ложно.
 *
 * @param bool   $condition
 * @param string $message
 *
 * @return void
 *
 * @throws RuntimeException
 */
function cAssertTrue(bool $condition, string $message): void
{
    if (!$condition)
    {
        throw new RuntimeException($message);
    }
}

/**
 * Бросает исключение, если значения не равны (строгое сравнение).
 *
 * @param mixed  $expected
 * @param mixed  $actual
 * @param string $message
 *
 * @return void
 *
 * @throws RuntimeException
 */
function cAssertEquals(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException(
            $message . ' Ожидалось: ' . var_export($expected, true) . ', получено: ' . var_export($actual, true)
        );
    }
}

echo '<pre>';

/**
 * Запуск интеграционных тестов для компонента smartperftesting:question.list.
 *
 * @return void
 */
function runSmartPerfTesting_TestingEditComponent(): void
{
    if (!Loader::includeModule('smartperftesting'))
    {
        die('Модуль smartperftesting не установлен' . PHP_EOL);
    }

    echo '<pre>';

    $createdTestIds = [];
    $createdQuestionIds = [];

    try
    {
        // Проверка прав администратора
        echo "Проверка: текущий пользователь имеет права администратора модуля\n";
        $isAdmin = TestService::isAdmin();
        echo "TestService::isAdmin() === " . ($isAdmin ? 'true' : 'false') . "\n";
        if (!$isAdmin)
        {
            echo "ВНИМАНИЕ: Тесты требуют прав администратора. Некоторые тесты могут не пройти.\n\n";
        }

        // 1. Создание теста с вопросами для тестирования
        echo "Тест 1: Подготовка данных (создание теста с вопросами)\n";

        $testService = new \SmartPerfTesting\Internal\Service\TestService();
        $uniqueName = 'COMPONENT_TESTING_EDIT_' . uniqid('', true);
        $createResult = $testService->saveTest([
            'ID' => 0,
            'NAME' => $uniqueName,
            'DESCRIPTION' => 'Тест для проверки компонента question.list',
            'ACTIVE' => 'Y',
            'PASSING_SCORE' => 70,
            'DURATION' => 30,
            'ALLOWED_INCORRECT_ATTEMPTS' => 3,
            'SHOW_AI_COMMENTS' => 'N',
            'SHOW_AI_COMMENTS_IN_RESULTS' => 'N',
            'SHOW_USER_ANSWERS' => 'Y',
            'SAVE_ADMIN_AI_COMMENT' => 'N',
        ]);
        cAssertTrue($createResult->isSuccess(), 'Создание теста должно завершиться успешно.');
        $createData = $createResult->getData();
        $testId = (int)$createData['test_id'];
        $createdTestIds[] = $testId;

        // Создаём вопросы
        $question1Id = QuestionTable::add([
            'TEST_ID' => $testId,
            'TEXT' => 'Первый вопрос компонента',
            'TYPE' => 'SINGLE',
            'SORT' => 100,
        ])->getId();
        $createdQuestionIds[] = $question1Id;

        $question2Id = QuestionTable::add([
            'TEST_ID' => $testId,
            'TEXT' => 'Второй вопрос компонента',
            'TYPE' => 'FREE',
            'SORT' => 200,
        ])->getId();
        $createdQuestionIds[] = $question2Id;

        echo "Создан тест с ID: {$testId}, вопросы: {$question1Id}, {$question2Id}\n";
        echo "OK\n\n";

        // 2. executeComponent — успешное выполнение
        echo "Тест 2: executeComponent() — успешное выполнение\n";

        $component = new SmartPerfQuestionListComponent(null);

        // Устанавливаем arParams через Reflection
        $refComponent = new ReflectionObject($component);
        $arParamsProp = $refComponent->getProperty('arParams');
        $arParamsProp->setAccessible(true);
        $arParamsProp->setValue($component, [
            'TEST_ID' => $testId,
        ]);

        $component->executeComponent();

        // Читаем arResult
        $arResultProp = $refComponent->getProperty('arResult');
        $arResultProp->setAccessible(true);
        $arResult = $arResultProp->getValue($component);

        cAssertTrue(isset($arResult['TEST']), 'В arResult должен быть ключ TEST.');
        cAssertTrue(isset($arResult['QUESTIONS']), 'В arResult должен быть ключ QUESTIONS.');
        cAssertEquals($testId, (int)$arResult['TEST']['ID'], 'ID теста в arResult должен совпадать.');
        cAssertEquals($uniqueName, $arResult['TEST']['NAME'], 'Имя теста в arResult должно совпадать.');
        cAssertEquals(2, count($arResult['QUESTIONS']), 'Должно быть 2 вопроса в arResult.');

        echo "OK\n\n";

        // 3. updateSortAction — успешное обновление сортировки
        echo "Тест 3: updateSortAction() — успешное обновление сортировки\n";

        // Меняем порядок: question2, question1
        $response = $component->updateSortAction($testId, [$question2Id, $question1Id]);

        cAssertTrue(is_array($response), 'Ответ updateSortAction должен быть массивом.');
        cAssertEquals('success', $response['status'] ?? null, 'При успешном обновлении статус должен быть success.');

        // Проверяем, что сортировка изменилась через сервис
        $service = new \SmartPerfTesting\Internal\Service\TestingEditService();
        $checkResult = $service->getTestDataAndQuestions($testId);
        cAssertTrue($checkResult->isSuccess(), 'Проверка сортировки должна быть успешной.');
        $checkData = $checkResult->getData();
        $questions = $checkData['questions'];
        cAssertEquals($question2Id, (int)$questions[0]['ID'], 'Первый вопрос должен быть question2.');
        cAssertEquals($question1Id, (int)$questions[1]['ID'], 'Второй вопрос должен быть question1.');

        echo "OK\n\n";

        // 4. deleteQuestionAction — успешное удаление вопроса
        echo "Тест 4: deleteQuestionAction() — успешное удаление вопроса\n";

        $deleteResponse = $component->deleteQuestionAction($question1Id);

        cAssertTrue(is_array($deleteResponse), 'Ответ deleteQuestionAction должен быть массивом.');
        cAssertEquals('success', $deleteResponse['status'] ?? null, 'При успешном удалении статус должен быть success.');

        // Проверяем, что вопрос удалён
        $deletedQuestion = QuestionTable::getById($question1Id)->fetch();
        cAssertTrue($deletedQuestion === false, 'Удалённый вопрос не должен существовать в БД.');

        echo "OK\n\n";

        // 5. updateSortAction — ошибка (несуществующий тест)
        echo "Тест 5: updateSortAction() — ошибка (несуществующий тест)\n";

        $errorResponse = $component->updateSortAction(999999, [$question2Id]);

        cAssertTrue(is_array($errorResponse), 'Ответ updateSortAction при ошибке должен быть массивом.');
        cAssertEquals('error', $errorResponse['status'] ?? null, 'При ошибке статус должен быть error.');
        cAssertTrue(!empty($errorResponse['errors']), 'При ошибке массив errors не должен быть пустым.');

        echo "OK\n\n";

        // 6. deleteQuestionAction — ошибка (несуществующий вопрос)
        echo "Тест 6: deleteQuestionAction() — ошибка (несуществующий вопрос)\n";

        $deleteErrorResponse = $component->deleteQuestionAction(999999);

        cAssertTrue(is_array($deleteErrorResponse), 'Ответ deleteQuestionAction при ошибке должен быть массивом.');
        cAssertEquals('error', $deleteErrorResponse['status'] ?? null, 'При ошибке статус должен быть error.');
        cAssertTrue(!empty($deleteErrorResponse['errors']), 'При ошибке массив errors не должен быть пустым.');

        echo "OK\n\n";

        echo "Все тесты компонента question.list выполнены успешно.\n";
    }
    catch (Throwable $e)
    {
        echo "ОШИБКА ТЕСТА КОМПОНЕНТА: " . $e->getMessage() . "\n";
        echo $e->getTraceAsString() . "\n";
    }
    finally
    {
        // Очистка созданных вопросов
        foreach ($createdQuestionIds as $questionId)
        {
            try
            {
                QuestionTable::delete($questionId);
            }
            catch (Throwable $cleanupException)
            {
                echo "Не удалось удалить вопрос {$questionId}: " . $cleanupException->getMessage() . "\n";
            }
        }

        // Очистка созданных тестов
        foreach ($createdTestIds as $testId)
        {
            try
            {
                TestTable::delete($testId);
            }
            catch (Throwable $cleanupException)
            {
                echo "Не удалось удалить тест {$testId}: " . $cleanupException->getMessage() . "\n";
            }
        }

        echo "\nОчистка завершена.\n";
        echo '</pre>';
    }
}

if (!defined('SMARTPERFTESTING_TEST_RUN_EMBEDDED'))
{
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

    runSmartPerfTesting_TestingEditComponent();

    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';
}

