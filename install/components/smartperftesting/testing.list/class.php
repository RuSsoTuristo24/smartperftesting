<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Config\Option;
use SmartPerfTesting\Internal\Service\TestListService;
use SmartPerfTesting\Internal\Service\AuthService;
use SmartPerfTesting\Internal\Access\AccessChecker;

/**
 * Компонент для отображения списка тестов.
 *
 * Отвечает за:
 * - получение списка активных тестов через TestListService;
 * - получение статуса идентификации пользователя через AuthService.
 *
 * Примечание: AJAX-действия аутентификации обрабатываются через контроллер
 * SmartPerfTesting\Infrastructure\Controller\Auth, а не через собственные методы компонента.
 */
class TestingListComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы со списком тестов.
     *
     * @var TestListService
     */
    private TestListService $testListService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->testListService = new TestListService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * Компонент не реализует собственные AJAX-действия через Controllerable.
     * AJAX-действия аутентификации обрабатываются через контроллер
     * SmartPerfTesting\Infrastructure\Controller\Auth.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [];
    }

    /**
     * Выполнение компонента: получение списка тестов и данных пользователя, подключение шаблона.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        $this->arResult['ENABLE_TWO_FACTOR_AUTH'] = Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y';

        $authService = new AuthService();
        $authData = $authService->getIdentifiedUserStatusAndData();
        $this->arResult['IS_USER_IDENTIFIED'] = $authData['IS_USER_IDENTIFIED'];
        $this->arResult['IDENTIFIED_USER_NAME'] = $authData['IDENTIFIED_USER_NAME'];
        $this->arResult['EXTERNAL_USER_ID'] = $authData['EXTERNAL_USER_ID'];

        $serviceResult = $this->testListService->getTestList($this->arResult['EXTERNAL_USER_ID']);

        if (!$serviceResult->isSuccess())
        {
            foreach ($serviceResult->getErrors() as $error)
            {
                ShowError($error->getMessage());
            }

            return;
        }

        $data = $serviceResult->getData();
        $this->arResult['TESTS'] = $data['TESTS'];
        $this->arResult['IS_ADMIN'] = AccessChecker::isAdmin();

        $this->includeComponentTemplate();
    }
}

