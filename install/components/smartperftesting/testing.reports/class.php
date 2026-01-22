<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Context;
use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Engine\ActionFilter;
use SmartPerfTesting\Internal\Service\ReportService;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент отчетов по тестированию модуля smartperftesting.
 *
 * Отвечает за:
 * - получение данных отчетов через ReportService;
 * - передачу данных в шаблон;
 * - обработку AJAX-действий экспорта в Excel и получения деталей попытки.
 */
class SmartPerfTestingReportsComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с отчетами.
     *
     * @var ReportService
     */
    private ReportService $reportService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->reportService = new ReportService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [
            'exportExcel' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
            'getAttemptDetails' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
            'deleteAttempts' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    /**
     * Выполнение компонента: получение данных отчетов и подключение шаблона.
     * Проверка прав выполняется в сервисе.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        $request = Context::getCurrent()->getRequest();
        $serviceResult = $this->reportService->getReportsData($request->toArray());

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
        $this->arResult['ATTEMPTS'] = $data['ATTEMPTS'];
        $this->arResult['FILTER'] = $data['FILTER'];
        $this->arResult['IS_ADMIN'] = $this->reportService->checkAdminPermissions();

        // Подключаем UI-расширение для label
        \Bitrix\Main\UI\Extension::load('ui.label');

        $this->includeComponentTemplate();
    }

    /**
     * AJAX-действие экспорта результатов в Excel.
     * Проверка прав выполняется в сервисе.
     *
     * @param array $filter
     *
     * @return array
     */
    public function exportExcelAction(array $filter = []): array
    {
        $serviceResult = $this->reportService->exportExcel($filter);

        if (!$serviceResult->isSuccess())
        {
            $errors = [];

            foreach ($serviceResult->getErrors() as $error)
            {
                $errors[] = ['message' => $error->getMessage()];
            }

            return [
                'status' => 'error',
                'errors' => $errors,
            ];
        }

        $data = $serviceResult->getData();

        return [
            'status' => 'success',
            'filename' => $data['filename'],
            'content' => $data['content'],
        ];
    }

    /**
     * AJAX-действие получения детальных результатов попытки.
     * Проверка прав выполняется в сервисе.
     *
     * @param int $attemptId
     *
     * @return array
     */
    public function getAttemptDetailsAction(int $attemptId): array
    {
        $serviceResult = $this->reportService->getAttemptDetails($attemptId);

        if (!$serviceResult->isSuccess())
        {
            $errors = [];

            foreach ($serviceResult->getErrors() as $error)
            {
                $errors[] = ['message' => $error->getMessage()];
            }

            return [
                'status' => 'error',
                'errors' => $errors,
            ];
        }

        $data = $serviceResult->getData();

        return [
            'status' => 'success',
            'details' => $data['details'],
        ];
    }

    /**
     * AJAX-действие удаления попыток (только для администраторов).
     *
     * @param array $attemptIds Массив ID попыток для удаления
     *
     * @return array
     */
    public function deleteAttemptsAction(array $attemptIds): array
    {
        $serviceResult = $this->reportService->deleteAttempts($attemptIds);

        if (!$serviceResult->isSuccess())
        {
            $errors = [];

            foreach ($serviceResult->getErrors() as $error)
            {
                $errors[] = ['message' => $error->getMessage()];
            }

            return [
                'status' => 'error',
                'errors' => $errors,
            ];
        }

        return [
            'status' => 'success',
            'data' => $serviceResult->getData(),
        ];
    }
}

