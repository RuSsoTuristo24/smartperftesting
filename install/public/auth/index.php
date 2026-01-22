<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

$APPLICATION->SetTitle('Авторизация');

$APPLICATION->IncludeComponent(
    'smartperftesting:auth.page',
    '',
    [],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
