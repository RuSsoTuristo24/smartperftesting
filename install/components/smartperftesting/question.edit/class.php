<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Engine\ActionFilter;
use SmartPerfTesting\Internal\Service\QuestionService;

// Загружаем модуль раньше всех остальных use-операторов
if (!Loader::includeModule('smartperftesting'))
{
    ShowError(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED'));

    return;
}

// Загружаем языковые файлы для класса компонента
Loc::loadMessages(__FILE__);

/**
 * Компонент редактирования вопроса модуля smartperftesting.
 *
 * Отвечает за:
 * - проверку прав администратора (выполняется в сервисе);
 * - получение данных вопроса через QuestionService;
 * - передачу данных в шаблон;
 * - обработку AJAX-действия сохранения вопроса.
 */
class SmartPerfQuestionEditComponent extends \CBitrixComponent implements Controllerable
{
    /**
     * Сервис для работы с вопросами.
     *
     * @var QuestionService
     */
    private QuestionService $questionService;

    /**
     * @param \CBitrixComponent|null $component
     */
    public function __construct($component = null)
    {
        parent::__construct($component);
        $this->questionService = new QuestionService();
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
        ];
    }

    /**
     * Выполнение компонента: получение данных вопроса и подключение шаблона.
     * Проверка прав выполняется в сервисе.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        $questionId = (int)$this->arParams['QUESTION_ID'];
        $testId = (int)$this->arParams['TEST_ID'];

        $serviceResult = $this->questionService->getQuestionData($questionId, $testId);

        if (!$serviceResult->isSuccess())
        {
            foreach ($serviceResult->getErrors() as $error)
            {
                ShowError($error->getMessage());
            }

            return;
        }

        $data = $serviceResult->getData();
        $this->arResult['QUESTION'] = $data['question'];
        $this->arResult['OPTIONS'] = $data['options'];
        $this->arResult['TEST_ID'] = $data['testId'];

        $this->includeComponentTemplate();
    }

    /**
     * AJAX-действие сохранения вопроса.
     * Проверка прав выполняется в сервисе.
     *
     * @param array $questionData Данные вопроса
     * @param array $options Массив вариантов ответов
     *
     * @return array
     */
    public function saveAction(array $questionData, array $options = []): array
    {
        $serviceResult = $this->questionService->saveQuestion($questionData, $options);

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
            'question_id' => $serviceResult->getData()['question_id'],
            'test_id' => $serviceResult->getData()['test_id'],
        ];
    }
}

