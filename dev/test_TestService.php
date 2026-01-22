<?php
// Простейший скрипт для проверки работы SmartPerfTesting\Internal\Service\TestService.
// Запускать в контексте Bitrix (через браузер или php -d variables_order=EGPCS ... с корректным DOCUMENT_ROOT).
//
// Пример URL:
//   /local/modules/smartperftesting/dev/test_TestService.php

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Model\TestTable;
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
 * Запуск тестов для TestService.
 *
 * @return void
 */
function runSmartPerfTesting_TestService(): void
{
    if (!Loader::includeModule('smartperftesting'))
    {
        die('Модуль smartperftesting не установлен' . PHP_EOL);
    }

    $service = new TestService();
    $createdTestIds = [];

    echo '<pre>';

    try
    {
    // 1. Режим создания (testId <= 0)
    echo "Тест 1: getTestData(0) — режим создания\n";
    $result = $service->getTestData(0);
    assertTrue($result->isSuccess(), 'Ожидался успешный Result для режима создания.');
    $data = $result->getData();
    assertTrue($data['isEdit'] === false, 'В режиме создания isEdit должен быть false.');
    $testDefaults = $data['test'];
    assertEquals('Y', $testDefaults['ACTIVE'], 'ACTIVE по умолчанию должен быть Y.');
    assertEquals(70, $testDefaults['PASSING_SCORE'], 'PASSING_SCORE по умолчанию должен быть 70.');
    assertEquals(40, $testDefaults['DURATION'], 'DURATION по умолчанию должен быть 40.');
    assertEquals(3, $testDefaults['ALLOWED_INCORRECT_ATTEMPTS'], 'ALLOWED_INCORRECT_ATTEMPTS по умолчанию должен быть 3.');
    assertEquals('Y', $testDefaults['SHOW_USER_ANSWERS'], 'SHOW_USER_ANSWERS по умолчанию должен быть Y.');
    assertEquals('N', $testDefaults['SAVE_ADMIN_AI_COMMENT'], 'SAVE_ADMIN_AI_COMMENT по умолчанию должен быть N.');
    echo "OK\n\n";

    // 2. Создание нового теста
    echo "Тест 2: saveTest() — создание нового теста\n";
    $uniqueName = 'TEST_TESTSERVICE_' . uniqid('', true);
    $createResult = $service->saveTest([
        'ID' => 0,
        'NAME' => $uniqueName,
        'DESCRIPTION' => 'Тест для проверки TestService::saveTest',
        'ACTIVE' => 'Y',
        'PASSING_SCORE' => 75,
        'DURATION' => 30,
        'ALLOWED_INCORRECT_ATTEMPTS' => 2,
        'SHOW_AI_COMMENTS' => 'Y',
        'SHOW_AI_COMMENTS_IN_RESULTS' => 'N',
        'SHOW_USER_ANSWERS' => 'Y',
        'SAVE_ADMIN_AI_COMMENT' => 'Y',
    ]);
    assertTrue($createResult->isSuccess(), 'Создание теста должно завершиться успешно.');
    $createData = $createResult->getData();
    $createdTestId = (int)$createData['test_id'];
    assertTrue($createdTestId > 0, 'test_id после создания должен быть > 0.');
    $createdTestIds[] = $createdTestId;

    $row = TestTable::getById($createdTestId)->fetch();
    assertTrue(is_array($row), 'Созданный тест должен существовать в БД.');
    assertEquals($uniqueName, $row['NAME'], 'Имя созданного теста должно совпадать с переданным.');
    assertEquals('Y', $row['ACTIVE'], 'ACTIVE должен быть нормализован к Y.');
    assertEquals(75, (int)$row['PASSING_SCORE'], 'PASSING_SCORE должен быть сохранён как 75.');
    assertEquals(2, (int)$row['ALLOWED_INCORRECT_ATTEMPTS'], 'ALLOWED_INCORRECT_ATTEMPTS должен быть сохранён как 2.');
    assertEquals('Y', $row['SHOW_AI_COMMENTS'], 'SHOW_AI_COMMENTS должен быть Y.');
    assertEquals('N', $row['SHOW_AI_COMMENTS_IN_RESULTS'], 'SHOW_AI_COMMENTS_IN_RESULTS должен быть N.');
    assertEquals('Y', $row['SHOW_USER_ANSWERS'], 'SHOW_USER_ANSWERS должен быть Y.');
    assertEquals('Y', $row['SAVE_ADMIN_AI_COMMENT'], 'SAVE_ADMIN_AI_COMMENT должен быть Y.');
    echo "OK\n\n";

    // 3. Режим редактирования существующего теста
    echo "Тест 3: getTestData(existingId) — режим редактирования\n";
    $editResult = $service->getTestData($createdTestId);
    assertTrue($editResult->isSuccess(), 'getTestData для существующего теста должен быть успешным.');
    $editData = $editResult->getData();
    assertTrue($editData['isEdit'] === true, 'Для существующего теста isEdit должен быть true.');
    $editTest = $editData['test'];
    assertEquals($createdTestId, (int)$editTest['ID'], 'ID теста из getTestData должен совпадать с созданным.');
    assertEquals($uniqueName, $editTest['NAME'], 'Имя теста из getTestData должно совпадать.');
    echo "OK\n\n";

    // 4. Обновление существующего теста
    echo "Тест 4: saveTest() — обновление существующего теста\n";
    $updatedName = $uniqueName . '_UPDATED';
    $updateResult = $service->saveTest([
        'ID' => $createdTestId,
        'NAME' => $updatedName,
        'DESCRIPTION' => $row['DESCRIPTION'],
        'ACTIVE' => 'N',
        'PASSING_SCORE' => 60,
        'DURATION' => 45,
        'ALLOWED_INCORRECT_ATTEMPTS' => 1,
        'SHOW_AI_COMMENTS' => 'N',
        'SHOW_AI_COMMENTS_IN_RESULTS' => 'Y',
        'SHOW_USER_ANSWERS' => 'N',
        'SAVE_ADMIN_AI_COMMENT' => 'N',
    ]);
    assertTrue($updateResult->isSuccess(), 'Обновление теста должно завершиться успешно.');
    $updatedRow = TestTable::getById($createdTestId)->fetch();
    assertEquals($updatedName, $updatedRow['NAME'], 'Имя теста после обновления должно измениться.');
    assertEquals('N', $updatedRow['ACTIVE'], 'ACTIVE должен быть N после обновления.');
    assertEquals(60, (int)$updatedRow['PASSING_SCORE'], 'PASSING_SCORE должен быть 60 после обновления.');
    assertEquals(1, (int)$updatedRow['ALLOWED_INCORRECT_ATTEMPTS'], 'ALLOWED_INCORRECT_ATTEMPTS должен быть 1 после обновления.');
    assertEquals('N', $updatedRow['SHOW_AI_COMMENTS'], 'SHOW_AI_COMMENTS должен быть N после обновления.');
    assertEquals('Y', $updatedRow['SHOW_AI_COMMENTS_IN_RESULTS'], 'SHOW_AI_COMMENTS_IN_RESULTS должен быть Y после обновления.');
    assertEquals('N', $updatedRow['SHOW_USER_ANSWERS'], 'SHOW_USER_ANSWERS должен быть N после обновления.');
    assertEquals('N', $updatedRow['SAVE_ADMIN_AI_COMMENT'], 'SAVE_ADMIN_AI_COMMENT должен быть N после обновления.');
    echo "OK\n\n";

    // 5. Валидация: пустое название
    echo "Тест 5: saveTest() — валидация пустого названия\n";
    $invalidResult = $service->saveTest([
        'ID' => 0,
        'NAME' => '',
    ]);
    assertTrue(!$invalidResult->isSuccess(), 'При пустом имени теста Result должен быть неуспешным.');
    $errors = $invalidResult->getErrorMessages();
    assertTrue(!empty($errors), 'При ошибке валидации должны быть сообщения об ошибке.');
    echo "Ошибки валидации (ожидаемо):\n";
    foreach ($errors as $errorMessage) 
    {
        echo ' - ' . $errorMessage . "\n";
    }
    echo "OK\n\n";

    // 6. Валидация: PASSING_SCORE вне диапазона
    echo "Тест 6: saveTest() — валидация PASSING_SCORE вне диапазона\n";
    $invalidScoreResult = $service->saveTest([
        'ID' => 0,
        'NAME' => 'Некорректный проходной балл',
        'PASSING_SCORE' => 200,
    ]);
    assertTrue(!$invalidScoreResult->isSuccess(), 'При PASSING_SCORE > 100 Result должен быть неуспешным.');
    echo "OK\n\n";

    // 7. Валидация: ALLOWED_INCORRECT_ATTEMPTS < 0
    echo "Тест 7: saveTest() — валидация отрицательного ALLOWED_INCORRECT_ATTEMPTS\n";
    $invalidAttemptsResult = $service->saveTest([
        'ID' => 0,
        'NAME' => 'Некорректное количество неправильных ответов',
        'ALLOWED_INCORRECT_ATTEMPTS' => -1,
    ]);
    assertTrue(!$invalidAttemptsResult->isSuccess(), 'При отрицательном ALLOWED_INCORRECT_ATTEMPTS Result должен быть неуспешным.');
    echo "OK\n\n";

        echo "Все тесты TestService выполнены успешно.\n";
        echo "Текущий пользователь имеет права администратора модуля (TestService::isAdmin() === true ?): ";
        echo \SmartPerfTesting\Internal\Service\TestService::isAdmin() ? "YES\n" : "NO\n";
    }
    catch (Throwable $e)
    {
        echo "ОШИБКА ТЕСТА: " . $e->getMessage() . "\n";
        echo $e->getTraceAsString() . "\n";
    }
    finally
    {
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

    runSmartPerfTesting_TestService();

    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';
}
