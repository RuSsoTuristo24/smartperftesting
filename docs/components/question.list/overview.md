# Компонент `smartperftesting:question.list`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:question.list` предоставляет интерфейс для управления вопросами теста (отображение списка вопросов).  
Доступен только администраторам (см. логику проверки прав в `TestingEditService::checkAdminPermissions()` через `AccessChecker::isAdmin()`).

Основные сценарии использования:

- просмотр списка вопросов теста;
- изменение порядка вопросов (перемещение вверх/вниз);
- удаление вопросов;
- переход к редактированию/созданию вопроса.

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/question.list/class.php`
- Класс компонента: `SmartPerfQuestionListComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:question.list',
    '',
    [
        'TEST_ID' => $_REQUEST['test_id'] ?? null,
    ]
);
```

### Параметры

- **`TEST_ID`**
  - **Тип**: `string|int`
  - **Источник по умолчанию**: `={$_REQUEST["test_id"]}`
  - **Назначение**: ID теста, для которого отображается список вопросов (обязательный параметр, должен быть > 0).

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Проверка установки модуля:
   - `Loader::includeModule('smartperftesting')`, при ошибке выводится `SMART_PERF_TESTING_MODULE_NOT_INSTALLED` и выполнение прекращается.
2. Получение данных теста и вопросов:
   - `$serviceResult = $this->testingEditService->getTestDataAndQuestions($testId);`
   - Сервис проверяет права администратора и валидирует `$testId`.
   - При ошибке:
     - все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
     - выполнение прекращается.
3. Подготовка `arResult`:
   - `$data = $serviceResult->getData();`
   - `$this->arResult['TEST'] = $data['test'];` — данные теста (ID, NAME, DESCRIPTION и др.);
   - `$this->arResult['QUESTIONS'] = $data['questions'];` — массив вопросов, отсортированный по `SORT` и `ID`.
4. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия

`SmartPerfQuestionListComponent` реализует `Controllerable` и объявляет действия в `configureActions()` с предфильтрами:

- `ActionFilter\Authentication()`;
- `ActionFilter\Csrf()`.

#### `updateSortAction($testId, $questionIds)`

Вход:

- **`$testId`** — ID теста (int);
- **`$questionIds`** — массив ID вопросов в новом порядке (array).

Логика:

1. Вызов сервиса:
   - `$this->testingEditService->updateQuestionSort((int)$testId, $questionIds);`
   - Сервис проверяет права администратора и обновляет поле `SORT` для каждого вопроса.
2. Обработка ошибок:
   - При исключении:
     - возвращается JSON:
       ```json
       {
         "status": "error",
         "errors": [
           { "message": "<текст ошибки>" }
         ]
       }
       ```
3. Успешное обновление:
   - Возвращается JSON:
     ```json
     {
       "status": "success"
     }
     ```

#### `deleteQuestionAction($questionId)`

Вход:

- **`$questionId`** — ID вопроса для удаления (int).

Логика:

1. Вызов сервиса:
   - `$this->testingEditService->deleteQuestion((int)$questionId);`
   - Сервис проверяет права администратора и удаляет вопрос через ORM.
2. Обработка ошибок:
   - При исключении:
     - возвращается JSON с `status = "error"` и сообщением об ошибке.
3. Успешное удаление:
   - Возвращается JSON:
     ```json
     {
       "status": "success"
     }
     ```

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\TestingEditService`
    - `getTestDataAndQuestions(int $testId): array`;
    - `updateQuestionSort(int $testId, array $questionIds): void`;
    - `deleteQuestion(int $questionId): void`;
  - `SmartPerfTesting\Internal\Access\AccessChecker`
    - `isAdmin()` (статический метод проверки прав).
- **Bitrix D7**:
  - `Bitrix\Main\Loader`;
  - `Bitrix\Main\Localization\Loc`;
  - `Bitrix\Main\Engine\Contract\Controllerable`;
  - `Bitrix\Main\Engine\ActionFilter\Authentication`;
  - `Bitrix\Main\Engine\ActionFilter\Csrf`.
- **ORM**:
  - `SmartPerfTesting\Internal\Model\TestTable`;
  - `SmartPerfTesting\Internal\Model\QuestionTable`.
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, JS-сообщения);
    - `lang/ru/.parameters.php` — фразы для параметров компонента.
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл;
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message(<?= Json::encode($jsMessages) ?>)`.
  - **Используемые фразы**:
    - В `lang/ru/class.php`: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`, `SMART_PERF_TESTING_TEST_ID_NOT_SPECIFIED`, `SMART_PERF_TESTING_TEST_NOT_FOUND`;
    - В `templates/.default/lang/ru/template.php`: все тексты интерфейса (заголовки, кнопки, сообщения, JS-уведомления);
    - В `lang/ru/.parameters.php`: названия параметров компонента.

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`;
  - компонент не продолжает выполнение.
- Нет прав администратора:
  - в `executeComponent()`:
    - сервис выбрасывает исключение с сообщением `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`;
    - выводится через `ShowError()`;
    - шаблон не подключается;
  - в AJAX-действиях:
    - сервис выбрасывает исключение;
    - возвращается JSON с `status = "error"` и сообщением о запрете.
- Тест не найден:
  - сервис выбрасывает исключение с сообщением `SMART_PERF_TESTING_TEST_NOT_FOUND`;
  - выводится через `ShowError()`;
  - шаблон не подключается.
- `TEST_ID` не указан или <= 0:
  - сервис выбрасывает исключение с сообщением `SMART_PERF_TESTING_TEST_ID_NOT_SPECIFIED`;
  - выводится через `ShowError()`;
  - шаблон не подключается.
- Ошибки при обновлении сортировки/удалении вопроса:
  - все сообщения приходят из `TestingEditService` (`Result::getErrors()`);
  - возвращаются в JSON‑ответе AJAX-действий.

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка списка вопросов

1. **Админ, существующий тест с вопросами**
   - Условие: пользователь — админ; `TEST_ID` указывает на существующий тест с вопросами.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['TEST']` содержит данные теста;
     - `arResult['QUESTIONS']` содержит массив вопросов, отсортированный по `SORT` и `ID`;
     - шаблон отображает список вопросов в виде карточек.

2. **Админ, существующий тест без вопросов**
   - Условие: пользователь — админ; `TEST_ID` указывает на существующий тест без вопросов.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['QUESTIONS']` — пустой массив;
     - шаблон отображает сообщение "В этом тесте пока нет вопросов".

3. **Не админ**
   - Условие: пользователь не является админом.
   - Ожидания:
     - вывод ошибки `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`;
     - шаблон не подключается.

4. **Тест не найден**
   - Условие: админ, `TEST_ID` указывает на несуществующий тест.
   - Ожидания:
     - вывод ошибки `SMART_PERF_TESTING_TEST_NOT_FOUND`;
     - шаблон не подключается.

5. **TEST_ID не указан**
   - Условие: админ, `TEST_ID` не задан или <= 0.
   - Ожидания:
     - вывод ошибки `SMART_PERF_TESTING_TEST_ID_NOT_SPECIFIED`;
     - шаблон не подключается.

### 6.2. AJAX-действия

6. **Успешное обновление сортировки**
   - Условие: админ, корректные `$testId` и `$questionIds`.
   - Ожидания:
     - ответ JSON: `{"status":"success"}`;
     - порядок вопросов обновлён в БД;
     - номера вопросов обновлены в интерфейсе.

7. **Ошибка при обновлении сортировки**
   - Условие: админ, некорректные данные (например, несуществующий `$testId`).
   - Ожидания:
     - ответ JSON: `{"status":"error","errors":[{"message":"..."}]}`;
     - порядок вопросов в БД не меняется.

8. **Успешное удаление вопроса**
   - Условие: админ, корректный `$questionId`.
   - Ожидания:
     - ответ JSON: `{"status":"success"}`;
     - вопрос удалён из БД;
     - карточка вопроса удалена из интерфейса;
     - если вопросов не осталось, страница перезагружается.

9. **Ошибка при удалении вопроса**
   - Условие: админ, некорректный `$questionId` (например, несуществующий).
   - Ожидания:
     - ответ JSON с `status = "error"` и сообщением об ошибке;
     - вопрос в БД не удаляется.

10. **Нет прав при AJAX**
    - Условие: не админ, вызов `updateSortAction` или `deleteQuestionAction`.
    - Ожидания:
      - ответ JSON с `status = "error"` и сообщением о запрете доступа.

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/question.list/templates/.default/style.css`.
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`.
  - **Используемые Bitrix UI классы:**
    - `ui-entity-editor-header-content-title-container`, `ui-entity-editor-header-title-text`, `ui-entity-editor-header-subtitle-text` — заголовки;
    - `ui-btn`, `ui-btn-light-border`, `ui-btn-success`, `ui-btn-sm`, `ui-btn-xs`, `ui-btn-icon-back`, `ui-btn-icon-angle-up`, `ui-btn-icon-angle-down` — кнопки со стандартными иконками;
    - `ui-tile-list`, `ui-tile-box`, `ui-tile-box-content`, `ui-tile-box-header`, `ui-tile-box-controls` — список вопросов;
    - `ui-label`, `ui-label-light`, `ui-label-primary`, `ui-label-fill`, `ui-label-sm` — метки;
    - `ui-alert`, `ui-alert-info`, `ui-alert-icon-info` — информационные сообщения;
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) и [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php).
  - **Ответственность:**
    - стилизация списка вопросов (карточки, отступы);
    - оформление кнопок перемещения и удаления;
    - адаптивная вёрстка для разных размеров экрана.

- **JS**
  - Файл: `install/components/smartperftesting/question.list/templates/.default/script.js`.
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`.
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM;
      - `BX.ajax.runComponentAction` — AJAX-запросы к компоненту (см. [документацию Bitrix AJAX](https://dev.1c-bitrix.ru/api_d7/bitrix/main/engine/controller/ajax.php));
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')`, `Extension::load('ui.buttons.icons')`, `Extension::load('ui.label')`, `Extension::load('ui.alerts')`, `Extension::load('ui.tilegrid')`, `Extension::load('ui.dialogs.messagebox')` — загрузка расширений (в `template.php`);
      - **Важно:** `ui.buttons.icons` необходимо загружать явно для отображения иконок в кнопках;
      - `BX.UI.Notification.Center.notify()` — уведомления (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php));
      - `BX.UI.Dialogs.MessageBox.confirm()` — стандартные диалоги подтверждения (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/dialogs/index.php));
      - Стандартные иконки кнопок: `ui-btn-icon-angle-up`, `ui-btn-icon-angle-down` (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/buttons/button.php));
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md).
  - **Ответственность:**
    - инициализация на `BX.ready`;
    - обработка кликов на кнопки "Вверх"/"Вниз" для перемещения вопросов (с поддержкой кликов по иконкам);
    - обработка кликов на кнопку "Удалить" с подтверждением через стандартный диалог Bitrix;
    - вызов `BX.ajax.runComponentAction` для обновления сортировки и удаления вопросов;
    - обновление номеров вопросов в интерфейсе после изменения порядка;
    - показ уведомлений через `BX.UI.Notification.Center.notify()`;
    - перезагрузка страницы, если после удаления вопросов не осталось.
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue). Для Vue-компонентов см. документацию по `$Bitrix.*` API.
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js;
      - [UI-библиотека Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php) — официальная документация;
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации.

