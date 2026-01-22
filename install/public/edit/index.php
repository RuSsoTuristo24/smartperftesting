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

$APPLICATION->SetTitle('Редактирование вопросов теста');

$APPLICATION->IncludeComponent(
    'smartperftesting:question.list',
    '',
    [
        'TEST_ID' => $_REQUEST['test_id'] ?? 0,
    ],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');

