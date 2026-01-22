<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Engine\ActionFilter;
use SmartPerfTesting\Internal\Service\QuotaService;
use SmartPerfTesting\Internal\Access\AccessChecker;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\UserTestQuotaTable;
use SmartPerfTesting\Internal\Model\ExternalUserTable;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));
    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент управления квотами прохождения тестов.
 *
 * Отвечает за:
 * - отображение списка пользователей с информацией о квотах;
 * - сброс квот для выбранных пользователей;
 * - массовые операции по сбросу квот;
 * - фильтрацию по тесту.
 */
class TestingQuotaManageComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с квотами.
     *
     * @var QuotaService
     */
    private QuotaService $quotaService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->quotaService = new QuotaService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [
            'resetQuota' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    /**
     * Подготовка параметров компонента.
     *
     * @param array $arParams
     *
     * @return array
     */
    public function onPrepareComponentParams($arParams): array
    {
        $arParams['TEST_ID'] = (int)($arParams['TEST_ID'] ?? 0);
        
        return $arParams;
    }

    /**
     * Выполнение компонента: получение данных квот и подключение шаблона.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        // Проверка прав администратора
        if (!AccessChecker::isAdmin())
        {
            ShowError(Loc::getMessage('SMART_PERF_TESTING_QUOTA_ACCESS_DENIED'));
            return;
        }

        $testId = $this->arParams['TEST_ID'];

        // Получаем список тестов для фильтра
        $tests = TestTable::getList([
            'filter' => ['ACTIVE' => 'Y'],
            'select' => ['ID', 'NAME'],
            'order' => ['NAME' => 'ASC']
        ])->fetchAll();

        $this->arResult['TESTS'] = $tests;
        $this->arResult['SELECTED_TEST_ID'] = $testId;

        // Получаем данные квот
        $quotaData = $this->getQuotaData($testId);
        $this->arResult['QUOTA_DATA'] = $quotaData;

        $this->includeComponentTemplate();
    }

    /**
     * Получает данные о квотах пользователей.
     *
     * @param int $testId ID теста (0 = все тесты)
     *
     * @return array
     */
    private function getQuotaData(int $testId): array
    {
        $filter = [];
        if ($testId > 0)
        {
            $filter['TEST_ID'] = $testId;
        }

        $quotas = UserTestQuotaTable::getList([
            'filter' => $filter,
            'select' => [
                '*',
                'TEST_NAME' => 'TEST.NAME',
                'USER_NAME' => 'EXTERNAL_USER.NAME',
                'USER_LAST_NAME' => 'EXTERNAL_USER.LAST_NAME',
                'USER_EMAIL' => 'EXTERNAL_USER.EMAIL',
                'USER_EXTERNAL_ID' => 'EXTERNAL_USER.EXTERNAL_ID',
                'TEST_MAX_ATTEMPTS' => 'TEST.MAX_ATTEMPTS'
            ],
            'order' => ['DATE_MODIFY' => 'DESC']
        ])->fetchAll();

        return $quotas;
    }

    /**
     * AJAX-действие сброса квот.
     *
     * @param int $testId ID теста
     * @param array $userIds Массив ID пользователей (пустой = все пользователи теста)
     *
     * @return array
     */
    public function resetQuotaAction(int $testId, array $userIds = []): array
    {
        if (!Loader::includeModule('smartperftesting'))
        {
            return [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED')]],
            ];
        }

        if (!AccessChecker::isAdmin())
        {
            return [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_QUOTA_ACCESS_DENIED')]],
            ];
        }

        global $USER;
        $adminUserId = (int)$USER->GetID();

        // Если массив пользователей пустой, получаем всех пользователей теста
        if (empty($userIds))
        {
            $quotas = UserTestQuotaTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['EXTERNAL_USER_ID']
            ])->fetchAll();

            // EXTERNAL_USER_ID - это ID записи в smart_perf_testing_external_user
            $userIds = array_column($quotas, 'EXTERNAL_USER_ID');
        }

        if (empty($userIds))
        {
            return [
                'status' => 'error',
                'errors' => [['message' => Loc::getMessage('SMART_PERF_TESTING_QUOTA_NO_USERS_FOUND')]],
            ];
        }

        // Сбрасываем квоты
        $result = $this->quotaService->resetQuota($testId, $userIds, $adminUserId);

        if (!$result->isSuccess())
        {
            return [
                'status' => 'error',
                'errors' => array_map(function($error)
                {
                    return ['message' => $error->getMessage()];
                }, $result->getErrors()),
            ];
        }

        return [
            'status' => 'success',
            'data' => [
                'message' => Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET_SUCCESS_COUNT', [
                    '#COUNT#' => count($userIds)
                ])
            ]
        ];
    }
}

