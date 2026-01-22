<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

$arComponentParameters = [
    'PARAMETERS' => [
        'QUESTION_ID' => [
            'NAME' => Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_PARAM_QUESTION_ID'),
            'TYPE' => 'STRING',
            'DEFAULT' => '={$_REQUEST["id"]}',
        ],
        'TEST_ID' => [
            'NAME' => Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_PARAM_TEST_ID'),
            'TYPE' => 'STRING',
            'DEFAULT' => '={$_REQUEST["test_id"]}',
        ],
    ],
];

