<?php

namespace SmartPerfTesting\Component\AuthPage;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Exception\AuthException;

if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));
    return;
}

class AuthPageComponent extends \CBitrixComponent
{
    /**
     * Конфигурирует действия компонента для AJAX.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [];
    }

    /**
     * Выполняет логику компонента.
     *
     * @return void
     */
    public function executeComponent()
    {
        global $APPLICATION;
        Loc::loadMessages(__FILE__);

        // Handle explicit logout request (кнопка "Войти под другим пользователем")
        if (isset($_GET['logout']) && $_GET['logout'] === 'Y')
        {
            // ✅ Используем AuthService для очистки сессии (логирование встроено в метод)
            $authService = new AuthService();
            $authService->clearSession();

            // Redirect to clear the GET parameter and prevent accidental re-logout или проблем с back
            LocalRedirect($APPLICATION->GetCurPage(false));
            return;
        }

        $authService = new AuthService();
        try
        {
            $authData = $authService->getIdentifiedUserStatusAndData();

            // Only redirect if user is identified AND not explicitly logging out
            if ($authData['IS_USER_IDENTIFIED'] && (!isset($_GET['logout']) || $_GET['logout'] !== 'Y'))
            {
                LocalRedirect('/smartperftesting/');
                return;
            }
        }
        catch (AuthException $e)
        {
            // Если пользователь не найден в БД, но в сессии есть ID, просто не редиректим, позволяя форме авторизации появиться.
            // Можно добавить логирование ошибки, если это необходимо.
            // ShowError($e->getMessage()); // Отображение ошибки здесь может быть нежелательно, так как страница все равно будет показывать форму.
        }
        catch (\Exception $e)
        {
            ShowError(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR'));
            // Возможно, здесь стоит также сбросить сессию, если это критическая ошибка, связанная с сессией
        }

        $this->includeComponentTemplate();
    }
}
