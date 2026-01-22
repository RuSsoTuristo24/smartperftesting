<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use SmartPerfTesting\Internal\Access\AccessChecker;

if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));
    return;
}

// Проверка прав администратора
if (!AccessChecker::isAdmin())
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED'));
    LocalRedirect('/smartperftesting/');
    return;
}

$testId = (int)($_REQUEST['test_id'] ?? 0);

$APPLICATION->SetTitle('Управление квотами попыток');

$APPLICATION->IncludeComponent(
    'smartperftesting:testing.quota.manage',
    '',
    [
        'TEST_ID' => $testId,
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');

