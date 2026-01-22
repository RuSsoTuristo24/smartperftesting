<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Engine\Contract\Controllerable;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Exception\AuthException;
use SmartPerfTesting\Internal\Access\AccessChecker;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент формы авторизации модуля smartperftesting.
 *
 * Отвечает за:
 * - получение данных формы авторизации через AuthService;
 * - передачу данных в шаблон;
 * - отображение формы авторизации, двухфакторной аутентификации и ручной регистрации.
 *
 * Примечание: AJAX-действия обрабатываются через контроллер SmartPerfTesting\Infrastructure\Controller\Auth,
 * а не через собственные методы компонента.
 */
class SmartPerfTestingAuthFormComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с авторизацией.
     *
     * @var AuthService
     */
    private AuthService $authService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->authService = new AuthService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * Компонент не реализует собственные AJAX-действия через Controllerable.
     * Вместо этого используется контроллер SmartPerfTesting\Infrastructure\Controller\Auth.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [];
    }

    /**
     * Выполнение компонента: получение данных формы авторизации и подключение шаблона.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        try
        {
            $formData = $this->authService->getAuthFormData();
            $this->arResult = array_merge($this->arResult, $formData);
        }
        catch (AuthException $e)
        {
            ShowError($e->getMessage());
            $this->setDefaultFormData();
        }
        catch (\Exception $e)
        {
            ShowError(Loc::getMessage('SMART_PERF_TESTING_GENERAL_ERROR'));
            $this->setDefaultFormData();
        }

        $this->includeComponentTemplate();
    }

    /**
     * Устанавливает значения по умолчанию для arResult при ошибке.
     *
     * @return void
     */
    private function setDefaultFormData(): void
    {
        // Получаем базовые настройки, которые не зависят от пользователя
        // Эти значения нужны для отображения формы даже при ошибке
        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $externalUserId = AccessChecker::getExternalUserId();

        $this->arResult['IS_USER_IDENTIFIED'] = false;
        $this->arResult['IDENTIFIED_USER_NAME'] = '';
        $this->arResult['EXTERNAL_USER_ID'] = $externalUserId;
        $this->arResult['ENABLE_TWO_FACTOR_AUTH'] = false; // Будет получено из сервиса при следующей загрузке
        $this->arResult['IS_ADMIN'] = false; // Будет получено из сервиса при следующей загрузке
        $this->arResult['MANUAL_INPUT_REQUIRED'] = true;
    }
}
