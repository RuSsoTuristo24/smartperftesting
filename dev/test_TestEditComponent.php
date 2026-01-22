<?php
// Простейший интеграционный тест для компонента smartperftesting:test.edit.
// Ожидается запуск под админ-пользователем.
//
// Пример URL:
//   /local/modules/smartperftesting/dev/test_TestEditComponent.php

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Model\TestTable;

// Подключаем класс компонента напрямую (используется и при встраиваемом запуске)
require_once $_SERVER['DOCUMENT_ROOT']
    . '/local/modules/smartperftesting/install/components/smartperftesting/test.edit/class.php';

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
 * Запуск интеграционных тестов для компонента smartperftesting:test.edit.
 *
 * @return void
 */
function runSmartPerfTesting_TestEditComponent(): void
{
    if (!Loader::includeModule('smartperftesting'))
    {
        die('Модуль smartperftesting не установлен' . PHP_EOL);
    }

    echo '<pre>';

    $createdTestIds = [];

    try
    {
    // Тест 1: executeComponent в режиме создания (TEST_ID = 0)
    echo "Тест 1: executeComponent — режим создания\n";

    $component = new SmartPerfTestEditComponent(null);

    // Устанавливаем arParams через Reflection
    $refComponent = new ReflectionObject($component);
    $arParamsProp = $refComponent->getProperty('arParams');
    $arParamsProp->setAccessible(true);
    $arParamsProp->setValue($component, [
        'TEST_ID' => 0,
    ]);

    $component->executeComponent();

    // Читаем arResult
    $arResultProp = $refComponent->getProperty('arResult');
    $arResultProp->setAccessible(true);
    $arResult = $arResultProp->getValue($component);

    cAssertTrue(isset($arResult['IS_EDIT']), 'В arResult должен быть ключ IS_EDIT.');
    cAssertEquals(false, $arResult['IS_EDIT'], 'В режиме создания IS_EDIT должен быть false.');
    cAssertTrue(isset($arResult['TEST']), 'В arResult должен быть ключ TEST.');
    cAssertEquals(0, (int)$arResult['TEST']['ID'], 'ID теста в режиме создания должен быть 0.');

    echo "OK\n\n";

    // Тест 2: saveAction — успешное создание теста
    echo "Тест 2: saveAction — создание нового теста\n";

    $uniqueName = 'COMPONENT_TEST_EDIT_' . uniqid('', true);
    $response = $component->saveAction([
        'ID' => 0,
        'NAME' => $uniqueName,
        'DESCRIPTION' => 'Создано через тест компонента test.edit',
        'ACTIVE' => 'Y',
        'PASSING_SCORE' => 80,
        'DURATION' => 15,
        'ALLOWED_INCORRECT_ATTEMPTS' => 1,
        'SHOW_AI_COMMENTS' => 'Y',
        'SHOW_AI_COMMENTS_IN_RESULTS' => 'Y',
        'SHOW_USER_ANSWERS' => 'Y',
        'SAVE_ADMIN_AI_COMMENT' => 'Y',
    ]);

    cAssertTrue(is_array($response), 'Ответ saveAction должен быть массивом.');
    cAssertEquals('success', $response['status'] ?? null, 'При успешном сохранении статус должен быть success.');
    $createdId = (int)($response['test_id'] ?? 0);
    cAssertTrue($createdId > 0, 'В ответе должен быть корректный test_id > 0.');
    $createdTestIds[] = $createdId;

    $row = TestTable::getById($createdId)->fetch();
    cAssertTrue(is_array($row), 'Созданный тест должен существовать в БД.');
    cAssertEquals($uniqueName, $row['NAME'], 'Имя теста в БД должно совпадать с переданным.');

    echo "OK\n\n";

    // Тест 3: saveAction — ошибка валидации (пустое имя)
    echo "Тест 3: saveAction — ошибка валидации пустого имени\n";

    $errorResponse = $component->saveAction([
        'ID' => 0,
        'NAME' => '',
    ]);

    cAssertTrue(is_array($errorResponse), 'Ответ saveAction при ошибке должен быть массивом.');
    cAssertEquals('error', $errorResponse['status'] ?? null, 'При ошибке статус должен быть error.');
    cAssertTrue(!empty($errorResponse['errors']), 'При ошибке валидации массив errors не должен быть пустым.');

    echo "OK\n\n";

        echo "Все тесты компонента test.edit выполнены успешно.\n";
    }
    catch (Throwable $e)
    {
        echo "ОШИБКА ТЕСТА КОМПОНЕНТА: " . $e->getMessage() . "\n";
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

    runSmartPerfTesting_TestEditComponent();

    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';
}