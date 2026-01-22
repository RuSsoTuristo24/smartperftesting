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
use Bitrix\Main\Engine\ActionFilter;
use SmartPerfTesting\Internal\Service\TestingEditService;

/**
 * Компонент отображения списка вопросов теста модуля smartperftesting.
 *
 * Отвечает за:
 * - проверку прав администратора (выполняется в сервисе);
 * - получение данных теста и списка вопросов через TestingEditService;
 * - передачу данных в шаблон;
 * - обработку AJAX-действий обновления сортировки и удаления вопросов.
 */
class SmartPerfQuestionListComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с вопросами теста.
     *
     * @var TestingEditService
     */
    private TestingEditService $testingEditService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->testingEditService = new TestingEditService();
    }

    /**
     * Описание AJAX-действий компонента.
     *
     * @return array
     */
    public function configureActions(): array
    {
        return [
            'updateSort' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
            'deleteQuestion' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
            'toggleRequired' => [
                'prefilters' => [
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    /**
     * Выполнение компонента: получение данных теста и вопросов и подключение шаблона.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        $testId = (int)$this->arParams['TEST_ID'];

        $serviceResult = $this->testingEditService->getTestDataAndQuestions($testId);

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
        $this->arResult['QUESTIONS'] = $data['questions'];

        $this->includeComponentTemplate();
    }

    /**
     * AJAX-действие обновления сортировки вопросов.
     *
     * @param int $testId ID теста
     * @param array $questionIds Массив ID вопросов в новом порядке
     *
     * @return array
     */
    public function updateSortAction(int $testId, array $questionIds): array
    {
        $serviceResult = $this->testingEditService->updateQuestionSort($testId, $questionIds);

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
        ];
    }

    /**
     * AJAX-действие удаления вопроса.
     *
     * @param int $questionId ID вопроса
     *
     * @return array
     */
    public function deleteQuestionAction(int $questionId): array
    {
        $serviceResult = $this->testingEditService->deleteQuestion($questionId);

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
        ];
    }

    /**
     * AJAX-действие переключения статуса "Обязательный" вопроса.
     *
     * @param int $questionId ID вопроса
     * @param string $isRequired Новое значение ('Y' или 'N')
     *
     * @return array
     */
    public function toggleRequiredAction(int $questionId, string $isRequired): array
    {
        $serviceResult = $this->testingEditService->toggleQuestionRequired($questionId, $isRequired);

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
        ];
    }
}

