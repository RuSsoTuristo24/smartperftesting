<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Engine\ActionFilter;
use SmartPerfTesting\Internal\Service\TestService;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент редактирования теста модуля smartperftesting.
 *
 * Отвечает за:
 * - проверку прав администратора;
 * - получение данных теста через TestService;
 * - передачу данных в шаблон;
 * - обработку AJAX-действия сохранения теста.
 */
class SmartPerfTestEditComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с тестами.
     *
     * @var TestService
     */
    private TestService $testService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->testService = new TestService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [
            'save' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
            'delete' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    /**
     * Выполнение компонента: получение данных теста и подключение шаблона.
     * Проверка прав выполняется в сервисе.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        $testId = (int)$this->arParams['TEST_ID'];

        $serviceResult = $this->testService->getTestData($testId);

        if (!$serviceResult->isSuccess())
        {
            foreach ($serviceResult->getErrors() as $error)
            {
                ShowError($error->getMessage());
            }

            return;
        }

        $data = $serviceResult->getData();
        $this->arResult['TEST'] = $data['test'];
        $this->arResult['IS_EDIT'] = $data['isEdit'];

        $this->includeComponentTemplate();
    }

    /**
     * AJAX-действие сохранения теста.
     * Проверка прав выполняется в сервисе.
     *
     * @param array $testData
     *
     * @return array
     */
    public function saveAction(array $testData): array
    {
        $serviceResult = $this->testService->saveTest($testData);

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
            'test_id' => $serviceResult->getData()['test_id'],
        ];
    }

    /**
     * AJAX-действие удаления теста.
     *
     * @param int $testId ID теста
     *
     * @return array
     */
    public function deleteAction(int $testId): array
    {
        $serviceResult = $this->testService->deleteTest($testId);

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

