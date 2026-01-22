# Компонент `smartperftesting:test.edit`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:test.edit` предоставляет интерфейс для создания и редактирования тестов модуля Smart Performance Testing.  
Доступен только администраторам (проверка прав выполняется в `TestService::getTestData()` и `TestService::saveTest()`).

Основные сценарии использования:

- создание нового теста;
- редактирование существующего теста;
- сохранение изменений через AJAX.

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/test.edit/class.php`
- Класс компонента: `SmartPerfTestEditComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:test.edit',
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
  - **Назначение**:
    - `null` или `0` — режим создания нового теста;
    - `>0` — режим редактирования существующего теста.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Определение идентификатора теста:
   - `$testId = (int)$this->arParams['TEST_ID'];`
2. Получение данных теста:
   - `$serviceResult = $this->testService->getTestData($testId);`
   - При неуспехе:
     - все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
     - выполнение прекращается.
3. Подготовка `arResult`:
   - `$data = $serviceResult->getData();`
   - `$this->arResult['TEST'] = $data['test'];`
   - `$this->arResult['IS_EDIT'] = $data['isEdit'];` (`true`, если редактирование существующего теста).
4. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия (`saveAction`)

`SmartPerfTestEditComponent` реализует `Controllerable` и объявляет действие `save` в `configureActions()` с предфильтрами:

- `ActionFilter\Authentication()`;
- `ActionFilter\Csrf()`.

#### `saveAction($testData)`

Вход:

- **`$testData`** — массив данных теста, отправляемый с фронтенда (структура определяется `TestService::saveTest` и JS‑логикой формы).

Логика:

1. Сохранение теста:
   - `$serviceResult = $this->testService->saveTest($testData);`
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
   - Ожидается, что `$serviceResult->getData()['test_id']` содержит ID теста.
   - Возвращается JSON:
     ```json
     {
       "status": "success",
       "test_id": <int>
     }
     ```

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\TestService`
    - `getTestData(int $testId)` — получает данные теста (включает проверку прав);
    - `saveTest(array $testData)` — сохраняет тест (включает проверку прав).
- **Bitrix D7**:
  - `Bitrix\Main\Loader`;
  - `Bitrix\Main\Localization\Loc`;
  - `Bitrix\Main\Engine\Contract\Controllerable`;
  - `Bitrix\Main\Engine\ActionFilter\Authentication`;
  - `Bitrix\Main\Engine\ActionFilter\Csrf`.
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, поля, JS-сообщения);
    - `lang/ru/.parameters.php` — фразы для параметров компонента;
    - `lang/ru/ajax.php` — фразы для AJAX-действий (если есть отдельный ajax.php).
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл;
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message(<?= Json::encode($jsMessages) ?>)`.
  - **Используемые фразы**:
    - В `lang/ru/class.php`: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, `SMART_PERF_TESTING_ACCESS_DENIED_TEST_EDIT_ADMIN_ONLY`;
    - В `templates/.default/lang/ru/template.php`: все тексты интерфейса (заголовки, поля, кнопки, JS-сообщения);
    - В `lang/ru/.parameters.php`: названия параметров компонента.

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`;
  - компонент не продолжает выполнение.
- Нет прав администратора:
  - в `executeComponent()`:
    - выводится `SMART_PERF_TESTING_ACCESS_DENIED_TEST_EDIT_ADMIN_ONLY`;
    - шаблон не подключается;
  - в `saveAction()`:
    - возвращается JSON с `status = "error"` и сообщением о запрете.
- Ошибки при загрузке/сохранении теста:
  - все сообщения приходят из `TestService` (`Result::getErrors()`);
  - выводятся в компоненте (через `ShowError`) или возвращаются в JSON‑ответе.

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка формы редактирования

1. **Админ, существующий тест**
   - Условие: пользователь — админ; `TEST_ID` указывает на существующий тест.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['IS_EDIT'] === true`;
     - `arResult['TEST']` содержит данные теста;
     - шаблон отображает форму с заполненными полями.

2. **Админ, новый тест**
   - Условие: пользователь — админ; `TEST_ID` не задан или `0`.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['IS_EDIT'] === false` (или аналогичное значение для режима создания);
     - `arResult['TEST']` содержит значения по умолчанию;
     - шаблон отображает пустую форму создания.

3. **Не админ**
   - Условие: пользователь не является админом.
   - Ожидания:
     - вывод ошибки `SMART_PERF_TESTING_ACCESS_DENIED_TEST_EDIT_ADMIN_ONLY`;
     - шаблон не подключается.

### 6.2. Сохранение через AJAX (`saveAction`)

4. **Успешное сохранение**
   - Условие: админ, корректный `$testData`.
   - Ожидания:
     - ответ JSON: `{"status":"success","test_id":<id>}`;
     - тест создан/обновлён в БД.

5. **Ошибка валидации/сохранения**
   - Условие: админ, некорректный `$testData` (например, не заполнены обязательные поля).
   - Ожидания:
     - ответ JSON: `{"status":"error","errors":[{"message":"..."}]}`;
     - тест в БД не создаётся/не меняется.

6. **Нет прав при AJAX**
   - Условие: не админ, вызов `saveAction`.
   - Ожидания:
     - ответ JSON с `status = "error"` и сообщением о запрете доступа.

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/test.edit/templates/.default/style.css`.
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`.
  - **Используемые Bitrix UI классы:**
    - `ui-ctl`, `ui-ctl-textbox`, `ui-ctl-textarea`, `ui-ctl-checkbox`, `ui-ctl-element`, `ui-ctl-label-text`, `ui-ctl-label-ext` — стандартные контролы форм;
    - `ui-btn`, `ui-btn-success`, `ui-btn-primary`, `ui-btn-light-border`, `ui-btn-sm`, `ui-btn-icon-back` — кнопки;
    - `ui-form-row`, `ui-form-label`, `ui-form-field` — структура формы;
    - `ui-entity-editor-header-content-title-container`, `ui-entity-editor-header-title-text` — заголовки;
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) и [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php).
  - **Ответственность:**
    - отступы между блоками (`.mb-large`, `.mb-medium`, `.mb-small-group`);
    - оформление карточек настроек (`.section-card`);
    - стилизация числовых полей (`.custom-number-input`);
    - поведение `textarea` описания (`#test-description`);
    - выравнивание текста чекбоксов и отступ формы.

- **JS**
  - Файл: `install/components/smartperftesting/test.edit/templates/.default/script.js`.
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`.
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM;
      - `BX.ajax.runComponentAction` — AJAX-запросы к компоненту (см. [документацию Bitrix AJAX](https://dev.1c-bitrix.ru/api_d7/bitrix/main/engine/controller/ajax.php));
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')` — загрузка расширения кнопок (в `template.php`);
      - `BX.UI.Notification.Center.notify()` — уведомления (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php));
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md).
  - **Ответственность:**
    - инициализация на `BX.ready`;
    - авто‑растяжение `textarea` описания;
    - сбор данных формы в объект `testData` (поля `ID`, `NAME`, `DESCRIPTION`, флаги `ACTIVE`, `SHOW_AI_COMMENTS` и др.);
    - вызов `BX.ajax.runComponentAction('smartperftesting:test.edit', 'save', { mode: 'class', data: { testData } })`;
    - показ уведомлений через `BX.UI.Notification.Center.notify()`;
    - редирект после успешного сохранения:
      - при редактировании — на `/smartperftesting/`;
      - при создании — на `/smartperftesting/edit/?test_id=<id>`.
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue). Для Vue-компонентов см. документацию по `$Bitrix.*` API.
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js;
      - [UI-библиотека Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php) — официальная документация;
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации.



