<?php
// Простейший скрипт для проверки работы SmartPerfTesting\Internal\Service\TestingEditService.
// Запускать в контексте Bitrix (через браузер или php -d variables_order=EGPCS ... с корректным DOCUMENT_ROOT).
//
// Пример URL:
//   /local/modules/smartperftesting/dev/test_TestingEditService.php

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Service\TestingEditService;
use SmartPerfTesting\Internal\Service\TestService;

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
function assertTrue(bool $condition, string $message): void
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
function assertEquals(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException(
            $message . ' Ожидалось: ' . var_export($expected, true) . ', получено: ' . var_export($actual, true)
        );
    }
}

/**
 * Запуск тестов для TestingEditService.
 *
 * @return void
 */
function runSmartPerfTesting_TestingEditService(): void
{
    if (!Loader::includeModule('smartperftesting'))
    {
        die('Модуль smartperftesting не установлен' . PHP_EOL);
    }

    $service = new TestingEditService();
    $testService = new TestService();
    $createdTestIds = [];
    $createdQuestionIds = [];

    echo '<pre>';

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

        // 1. Создание теста для тестирования
        echo "Тест 1: Создание теста для тестирования\n";
        $uniqueName = 'TEST_TESTINGEDIT_' . uniqid('', true);
        $createResult = $testService->saveTest([
            'ID' => 0,
            'NAME' => $uniqueName,
            'DESCRIPTION' => 'Тест для проверки TestingEditService',
            'ACTIVE' => 'Y',
            'PASSING_SCORE' => 70,
            'DURATION' => 30,
            'ALLOWED_INCORRECT_ATTEMPTS' => 3,
            'SHOW_AI_COMMENTS' => 'N',
            'SHOW_AI_COMMENTS_IN_RESULTS' => 'N',
            'SHOW_USER_ANSWERS' => 'Y',
            'SAVE_ADMIN_AI_COMMENT' => 'N',
        ]);
        assertTrue($createResult->isSuccess(), 'Создание теста должно завершиться успешно.');
        $createData = $createResult->getData();
        $testId = (int)$createData['test_id'];
        assertTrue($testId > 0, 'test_id после создания должен быть > 0.');
        $createdTestIds[] = $testId;
        echo "Создан тест с ID: {$testId}\n";
        echo "OK\n\n";

        // 2. Создание вопросов для теста
        echo "Тест 2: Создание вопросов для теста\n";
        $question1Id = QuestionTable::add([
            'TEST_ID' => $testId,
            'TEXT' => 'Первый вопрос',
            'TYPE' => 'SINGLE',
            'SORT' => 100,
        ])->getId();
        $createdQuestionIds[] = $question1Id;

        $question2Id = QuestionTable::add([
            'TEST_ID' => $testId,
            'TEXT' => 'Второй вопрос',
            'TYPE' => 'FREE',
            'SORT' => 200,
        ])->getId();
        $createdQuestionIds[] = $question2Id;

        $question3Id = QuestionTable::add([
            'TEST_ID' => $testId,
            'TEXT' => 'Третий вопрос',
            'TYPE' => 'SINGLE',
            'SORT' => 300,
        ])->getId();
        $createdQuestionIds[] = $question3Id;

        echo "Создано 3 вопроса: {$question1Id}, {$question2Id}, {$question3Id}\n";
        echo "OK\n\n";

        // 3. getTestDataAndQuestions — успешное получение данных
        echo "Тест 3: getTestDataAndQuestions() — успешное получение данных\n";
        $result = $service->getTestDataAndQuestions($testId);
        assertTrue($result->isSuccess(), 'getTestDataAndQuestions должен вернуть успешный Result.');
        $data = $result->getData();
        assertTrue(isset($data['test']), 'В данных должен быть ключ test.');
        assertTrue(isset($data['questions']), 'В данных должен быть ключ questions.');
        assertEquals($testId, (int)$data['test']['ID'], 'ID теста должен совпадать.');
        assertEquals($uniqueName, $data['test']['NAME'], 'Имя теста должно совпадать.');
        assertEquals(3, count($data['questions']), 'Должно быть 3 вопроса.');
        // Проверка сортировки
        $firstQuestion = $data['questions'][0];
        assertEquals($question1Id, (int)$firstQuestion['ID'], 'Первый вопрос должен быть с SORT=100.');
        assertEquals(100, (int)$firstQuestion['SORT'], 'SORT первого вопроса должен быть 100.');
        echo "OK\n\n";

        // 4. updateQuestionSort — обновление сортировки
        echo "Тест 4: updateQuestionSort() — обновление сортировки\n";
        // Меняем порядок: question3, question1, question2
        $newOrder = [$question3Id, $question1Id, $question2Id];
        $sortResult = $service->updateQuestionSort($testId, $newOrder);
        assertTrue($sortResult->isSuccess(), 'updateQuestionSort должен вернуть успешный Result.');

        // Проверяем, что сортировка изменилась
        $checkResult = $service->getTestDataAndQuestions($testId);
        $checkData = $checkResult->getData();
        $questions = $checkData['questions'];
        assertEquals($question3Id, (int)$questions[0]['ID'], 'Первый вопрос должен быть question3.');
        assertEquals($question1Id, (int)$questions[1]['ID'], 'Второй вопрос должен быть question1.');
        assertEquals($question2Id, (int)$questions[2]['ID'], 'Третий вопрос должен быть question2.');
        assertEquals(100, (int)$questions[0]['SORT'], 'SORT первого вопроса должен быть 100.');
        assertEquals(200, (int)$questions[1]['SORT'], 'SORT второго вопроса должен быть 200.');
        assertEquals(300, (int)$questions[2]['SORT'], 'SORT третьего вопроса должен быть 300.');
        echo "OK\n\n";

        // 5. deleteQuestion — удаление вопроса
        echo "Тест 5: deleteQuestion() — удаление вопроса\n";
        $deleteResult = $service->deleteQuestion($question2Id);
        assertTrue($deleteResult->isSuccess(), 'deleteQuestion должен вернуть успешный Result.');

        // Проверяем, что вопрос удалён
        $deletedQuestion = QuestionTable::getById($question2Id)->fetch();
        assertTrue($deletedQuestion === false, 'Удалённый вопрос не должен существовать в БД.');

        // Проверяем, что осталось 2 вопроса
        $afterDeleteResult = $service->getTestDataAndQuestions($testId);
        $afterDeleteData = $afterDeleteResult->getData();
        assertEquals(2, count($afterDeleteData['questions']), 'После удаления должно остаться 2 вопроса.');
        echo "OK\n\n";

        // 6. getTestDataAndQuestions — тест не найден
        echo "Тест 6: getTestDataAndQuestions() — тест не найден\n";
        $notFoundResult = $service->getTestDataAndQuestions(999999);
        assertTrue(!$notFoundResult->isSuccess(), 'При несуществующем тесте Result должен быть неуспешным.');
        $errors = $notFoundResult->getErrorMessages();
        assertTrue(!empty($errors), 'При ошибке должны быть сообщения об ошибке.');
        echo "OK\n\n";

        // 7. getTestDataAndQuestions — неверный TEST_ID (<= 0)
        echo "Тест 7: getTestDataAndQuestions() — неверный TEST_ID (<= 0)\n";
        $invalidIdResult = $service->getTestDataAndQuestions(0);
        assertTrue(!$invalidIdResult->isSuccess(), 'При TEST_ID=0 Result должен быть неуспешным.');
        echo "OK\n\n";

        // 8. updateQuestionSort — пустой массив questionIds
        echo "Тест 8: updateQuestionSort() — пустой массив questionIds\n";
        $emptySortResult = $service->updateQuestionSort($testId, []);
        assertTrue($emptySortResult->isSuccess(), 'updateQuestionSort с пустым массивом должен быть успешным.');
        echo "OK\n\n";

        // 9. deleteQuestion — несуществующий вопрос
        echo "Тест 9: deleteQuestion() — несуществующий вопрос\n";
        $deleteNotFoundResult = $service->deleteQuestion(999999);
        assertTrue(!$deleteNotFoundResult->isSuccess(), 'При удалении несуществующего вопроса Result должен быть неуспешным.');
        echo "OK\n\n";

        echo "Все тесты TestingEditService выполнены успешно.\n";
    }
    catch (Throwable $e)
    {
        echo "ОШИБКА ТЕСТА: " . $e->getMessage() . "\n";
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

    runSmartPerfTesting_TestingEditService();

    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';
}

