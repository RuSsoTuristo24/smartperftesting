<?php
require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Exception\AuthException;

if (!Loader::includeModule('smartperftesting')) {
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));
    return;
}

$authService = new AuthService();
try {
    $authData = $authService->getIdentifiedUserStatusAndData();
    if (!$authData['IS_USER_IDENTIFIED']) {
        LocalRedirect('/smartperftesting/auth/');
        return;
    }
} catch (AuthException $e) {
    LocalRedirect('/smartperftesting/auth/');
    return;
} catch (\Exception $e) {
    LocalRedirect('/smartperftesting/auth/');
    return;
}

$testId = (int)($_REQUEST['test_id'] ?? 0);

if ($testId > 0) {
    $APPLICATION->SetTitle('Настройки теста');
} else {
    $APPLICATION->SetTitle('Создание теста');
}

$APPLICATION->IncludeComponent(
    'smartperftesting:test.edit',
    '',
    [
        'TEST_ID' => $testId,
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');

