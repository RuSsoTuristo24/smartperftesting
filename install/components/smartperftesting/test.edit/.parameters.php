<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

$arComponentParameters = [
    'PARAMETERS' => [
        'TEST_ID' => [
            'NAME' => 'ID теста (для редактирования)',
            'TYPE' => 'STRING',
            'DEFAULT' => '={$_REQUEST["test_id"]}',
        ],
    ],
];

