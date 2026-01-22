<?php
// Скрипт для генерации демо-данных.
// Запускать через командную PHP-строку в админке или скопировав в корень сайта.

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;

require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");

if (!Loader::includeModule('smartperftesting')) {
    die('Модуль smartperftesting не установлен');
}

// 1. Создаем Тест
$resultTest = TestTable::add([
    'NAME' => 'Основы Bitrix Framework',
    'DESCRIPTION' => 'Тест на знание базовых принципов работы с D7 и ORM.',
    'ACTIVE' => 'Y',
    'PASSING_SCORE' => 80
]);

if (!$resultTest->isSuccess()) {
    echo "Ошибка создания теста: " . implode(', ', $resultTest->getErrorMessages());
    die();
}

$testId = $resultTest->getId();
echo "Тест создан. ID: {$testId}<br>";

// 2. Вопрос с вариантами ответов (SINGLE)
$resultQ1 = QuestionTable::add([
    'TEST_ID' => $testId,
    'TEXT' => 'Какая папка предназначена для ядра D7?',
    'TYPE' => 'SINGLE',
    'SORT' => 100
]);
$q1Id = $resultQ1->getId();

OptionTable::add(['QUESTION_ID' => $q1Id, 'TEXT' => '/bitrix/modules', 'IS_CORRECT' => 'N']);
OptionTable::add(['QUESTION_ID' => $q1Id, 'TEXT' => '/bitrix/lib', 'IS_CORRECT' => 'Y']); // Допустим, упрощенно
OptionTable::add(['QUESTION_ID' => $q1Id, 'TEXT' => '/local/lib', 'IS_CORRECT' => 'N']);

echo "Вопрос 1 (SINGLE) создан.<br>";

// 3. Вопрос свободного типа (FREE)
$resultQ2 = QuestionTable::add([
    'TEST_ID' => $testId,
    'TEXT' => 'Опишите преимущества использования ORM по сравнению с CDatabase::Query.',
    'TYPE' => 'FREE',
    'REFERENCE_ANSWER' => 'ORM обеспечивает безопасность (автоматическое экранирование), объектно-ориентированный подход, поддержку событий и более удобную работу с данными без написания SQL.',
    'SORT' => 200
]);

echo "Вопрос 2 (FREE) создан.<br>";

echo "Демо-данные успешно сгенерированы.";

