<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

$questionId = (int)($_REQUEST['id'] ?? 0);
$testId = (int)($_REQUEST['test_id'] ?? 0);

if ($questionId > 0) {
    $APPLICATION->SetTitle('Редактирование вопроса');
} else {
    $APPLICATION->SetTitle('Создание вопроса');
}

$APPLICATION->IncludeComponent(
    'smartperftesting:question.edit',
    '',
    [
        'QUESTION_ID' => $questionId,
        'TEST_ID' => $testId,
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');

