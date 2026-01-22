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
    // Если произошла ошибка аутентификации (например, пользователь не найден в БД, но есть ID в сессии)
    // Сессия уже будет очищена внутри getIdentifiedUserStatusAndData
    LocalRedirect('/smartperftesting/auth/');
    return;
} catch (\Exception $e) {
    // Общая ошибка, также перенаправляем на страницу авторизации
    LocalRedirect('/smartperftesting/auth/');
    return;
}

$APPLICATION->SetTitle('Список тестов');

$APPLICATION->IncludeComponent(
    'smartperftesting:testing.list',
    '',
    [],
    false
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');

