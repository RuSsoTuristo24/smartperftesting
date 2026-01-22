# Компонент `smartperftesting:question.edit`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:question.edit` предоставляет интерфейс для создания и редактирования вопросов тестов модуля Smart Performance Testing.  
Доступен только администраторам (проверка прав выполняется в `QuestionService::getQuestionData()` и `QuestionService::saveQuestion()`).

Основные сценарии использования:

- создание нового вопроса для теста;
- редактирование существующего вопроса;
- сохранение изменений через AJAX;
- управление вариантами ответов для вопросов типа SINGLE и MULTI;
- настройка эталонного ответа и критериев проверки для вопросов типа FREE.

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/question.edit/class.php`
- Класс компонента: `SmartPerfQuestionEditComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:question.edit',
    '',
    [
        'QUESTION_ID' => $_REQUEST['id'] ?? null,
        'TEST_ID' => $_REQUEST['test_id'] ?? null,
    ]
);
```

### Параметры

- **`QUESTION_ID`**
  - **Тип**: `string|int`
  - **Источник по умолчанию**: `={$_REQUEST["id"]}`
  - **Назначение**:
    - `null` или `0` — режим создания нового вопроса;
    - `>0` — режим редактирования существующего вопроса.

- **`TEST_ID`**
  - **Тип**: `string|int`
  - **Источник по умолчанию**: `={$_REQUEST["test_id"]}`
  - **Назначение**:
    - Обязателен для режима создания нового вопроса;
    - Используется для привязки вопроса к тесту.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Определение идентификаторов:
   - `$questionId = (int)$this->arParams['QUESTION_ID'];`
   - `$testId = (int)$this->arParams['TEST_ID'];`
2. Получение данных вопроса:
   - `$serviceResult = $this->questionService->getQuestionData($questionId, $testId);`
   - При неуспехе:
     - все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
     - выполнение прекращается.
3. Подготовка `arResult`:
   - `$data = $serviceResult->getData();`
   - `$this->arResult['QUESTION'] = $data['question'];` — данные вопроса (ID, TEXT, TYPE, REFERENCE_ANSWER, VALIDATION_RULES, POINTS, SORT и др.);
   - `$this->arResult['OPTIONS'] = $data['options'];` — массив вариантов ответов (для SINGLE/MULTI);
   - `$this->arResult['TEST_ID'] = $data['testId'];` — ID теста.
4. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия (`saveAction`)

`SmartPerfQuestionEditComponent` реализует `Controllerable` и объявляет действие `save` в `configureActions()` с предфильтрами:

- `ActionFilter\Authentication()`;
- `ActionFilter\Csrf()`.

#### `saveAction($questionData, $options)`

Вход:

- **`$questionData`** — массив данных вопроса, отправляемый с фронтенда (ID, TEST_ID, TEXT, TYPE, REFERENCE_ANSWER, VALIDATION_RULES, POINTS, SORT);
- **`$options`** — массив вариантов ответов (для SINGLE/MULTI), каждый элемент содержит TEXT и IS_CORRECT.

Логика:

1. Сохранение вопроса:
   - `$serviceResult = $this->questionService->saveQuestion($questionData, $options);`
   - Сервис автоматически проверяет права администратора и установку модуля.
2. Обработка ошибок:
   - При неуспехе:
     - каждая ошибка из `$serviceResult->getErrors()` преобразуется в массив `{"message": "<text>"}`;
     - возвращается JSON:
       ```json
       {
         "status": "error",
         "errors": [ ... ]
       }
       ```
3. Успешное сохранение:
   - Ожидается, что `$serviceResult->getData()['question_id']` содержит ID вопроса.
   - Ожидается, что `$serviceResult->getData()['test_id']` содержит ID теста.
   - Возвращается JSON:
     ```json
     {
       "status": "success",
       "question_id": <int>,
       "test_id": <int>
     }
     ```

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\QuestionService`
    - `getQuestionData(int $questionId, int $testId)` — получает данные вопроса (включает проверку прав);
    - `saveQuestion(array $questionData, array $options)` — сохраняет вопрос (включает проверку прав).
- **Bitrix D7**:
  - `Bitrix\Main\Loader`;
  - `Bitrix\Main\Localization\Loc`;
  - `Bitrix\Main\Engine\Contract\Controllerable`;
  - `Bitrix\Main\Engine\ActionFilter\Authentication`;
  - `Bitrix\Main\Engine\ActionFilter\Csrf`.
- **Внешние библиотеки**:
  - EasyMDE (Markdown редактор) — подключается из `/local/modules/smartperftesting/assets/easymde/`.
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, поля, JS-сообщения);
    - `lang/ru/.parameters.php` — фразы для параметров компонента;
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл;
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message(<?= Json::encode($jsMessages) ?>)`.
  - **Используемые фразы**:
    - В `lang/ru/class.php`: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`;
    - В `templates/.default/lang/ru/template.php`: все тексты интерфейса (заголовки, поля, кнопки, JS-сообщения);
    - В `lang/ru/.parameters.php`: названия параметров компонента.

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`;
  - компонент не продолжает выполнение.
- Нет прав администратора:
  - в `executeComponent()`:
    - выводится `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`;
    - шаблон не подключается;
  - в `saveAction()`:
    - возвращается JSON с `status = "error"` и сообщением о запрете.
- Ошибки при загрузке/сохранении вопроса:
  - все сообщения приходят из `QuestionService` (`Result::getErrors()`);
  - выводятся в компоненте (через `ShowError`) или возвращаются в JSON‑ответе.
- Типы вопросов:
  - **SINGLE** — одиночный выбор, требуется минимум один вариант ответа;
  - **MULTI** — множественный выбор, требуется минимум один вариант ответа;
  - **FREE** — свободный ответ, требуется эталонный ответ для проверки через AI.

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка формы редактирования

1. **Админ, существующий вопрос**
   - Условие: пользователь — админ; `QUESTION_ID` указывает на существующий вопрос.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['QUESTION']` содержит данные вопроса;
     - `arResult['OPTIONS']` содержит варианты ответов (для SINGLE/MULTI);
     - шаблон отображает форму с заполненными полями.

2. **Админ, новый вопрос**
   - Условие: пользователь — админ; `QUESTION_ID` не задан или `0`, `TEST_ID` задан.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['QUESTION']` содержит значения по умолчанию;
     - `arResult['OPTIONS']` пустой массив (для SINGLE/MULTI);
     - шаблон отображает пустую форму создания.

3. **Не админ**
   - Условие: пользователь не является админом.
   - Ожидания:
     - вывод ошибки `SMART_PERF_TESTING_ACCESS_DENIED_ADMIN_ONLY`;
     - шаблон не подключается.

### 6.2. Сохранение через AJAX (`saveAction`)

4. **Успешное сохранение (SINGLE/MULTI)**
   - Условие: админ, корректный `$questionData` и `$options`.
   - Ожидания:
     - ответ JSON: `{"status":"success","question_id":<id>,"test_id":<id>}`;
     - вопрос создан/обновлён в БД;
     - варианты ответов сохранены.

5. **Успешное сохранение (FREE)**
   - Условие: админ, корректный `$questionData` с REFERENCE_ANSWER.
   - Ожидания:
     - ответ JSON: `{"status":"success","question_id":<id>,"test_id":<id>}`;
     - вопрос создан/обновлён в БД.

6. **Ошибка валидации/сохранения**
   - Условие: админ, некорректный `$questionData` (например, не заполнен TEXT).
   - Ожидания:
     - ответ JSON: `{"status":"error","errors":[{"message":"..."}]}`;
     - вопрос в БД не создаётся/не меняется.

7. **Нет прав при AJAX**
   - Условие: не админ, вызов `saveAction`.
   - Ожидания:
     - ответ JSON с `status = "error"` и сообщением о запрете доступа.

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/question.edit/templates/.default/style.css`
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`.
  - **Используемые Bitrix UI классы:**
    - `ui-ctl`, `ui-ctl-textbox`, `ui-ctl-textarea`, `ui-ctl-checkbox`, `ui-ctl-element`, `ui-ctl-label-text`, `ui-ctl-label-ext` — стандартные контролы форм;
    - `ui-btn`, `ui-btn-success`, `ui-btn-primary`, `ui-btn-light-border`, `ui-btn-sm`, `ui-btn-icon-back`, `ui-btn-xs`, `ui-btn-danger` — кнопки;
    - `ui-form-row`, `ui-form-label`, `ui-form-field` — структура формы;
    - `ui-entity-editor-header-content-title-container`, `ui-entity-editor-header-title-text` — заголовки;
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) и [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php).
  - **Ответственность:**
    - отступы между блоками (`.mb-large`, `.mb-medium`, `.mb-small-group`);
    - оформление карточек настроек (`.section-card`);
    - стилизация вариантов ответов (`.option-row`, `.option-controls-group`);
    - автоматическое растяжение textarea (`.ui-ctl-element`);
    - стилизация EasyMDE редактора.

- **JS**
  - Файл: `install/components/smartperftesting/question.edit/templates/.default/script.js`
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`.
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM;
      - `BX.ajax.runComponentAction` — AJAX-запросы к компоненту (см. [документацию Bitrix AJAX](https://dev.1c-bitrix.ru/api_d7/bitrix/main/engine/controller/ajax.php));
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')` — загрузка расширения кнопок (в `template.php`);
      - `BX.UI.Notification.Center.notify()` — уведомления (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php));
    - **Внешние библиотеки:**
      - EasyMDE — Markdown редактор для поля "Текст вопроса";
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md).
  - **Ответственность:**
    - инициализация на `BX.ready`;
    - инициализация EasyMDE для поля "Текст вопроса";
    - переключение между типами вопросов (SINGLE/MULTI/FREE);
    - управление вариантами ответов (добавление, удаление);
    - авто‑растяжение textarea для вариантов ответов и эталонного ответа;
    - сбор данных формы в объект `questionData` и массив `options`;
    - вызов `BX.ajax.runComponentAction('smartperftesting:question.edit', 'save', { mode: 'class', data: { questionData, options } })`;
    - показ уведомлений через `BX.UI.Notification.Center.notify()`;
    - редирект после успешного сохранения на `/smartperftesting/edit/?test_id=<id>`.
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue). Для Vue-компонентов см. документацию по `$Bitrix.*` API.
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js;
      - [UI-библиотека Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php) — официальная документация;
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации.

