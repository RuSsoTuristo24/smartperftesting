<?php
// Общий раннер для dev-тестов модуля smartperftesting.
// Запускает по очереди:
// - тесты сервисов (TestService, TestingEditService);
// - интеграционные тесты компонентов (test.edit, question.list).
//
// Структура тестов:
//   dev/services/     - тесты сервисов
//   dev/components/  - тесты компонентов
//
// Пример URL:
//   /local/modules/smartperftesting/dev/run_all_tests.php

define('SMARTPERFTESTING_TEST_RUN_EMBEDDED', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

// Тесты сервисов
require_once __DIR__ . '/services/TestService.php';
require_once __DIR__ . '/services/TestingEditService.php';

// Тесты компонентов
require_once __DIR__ . '/components/test.edit.php';
require_once __DIR__ . '/components/question.list.php';

echo '<pre>';
echo "=== Запуск всех dev-тестов модуля smartperftesting ===\n\n";

runSmartPerfTesting_TestService();

echo "\n----------------------------------------\n\n";

runSmartPerfTesting_TestEditComponent();

echo "\n----------------------------------------\n\n";

runSmartPerfTesting_TestingEditService();

echo "\n----------------------------------------\n\n";

runSmartPerfTesting_TestingEditComponent();

echo "\n=== Завершение запуска всех dev-тестов ===\n";
echo '</pre>';

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php';


