# Компонент `smartperftesting:testing.reports`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:testing.reports` предоставляет интерфейс для просмотра отчетов по результатам прохождения тестов модуля Smart Performance Testing.  
Доступен администраторам и внешним пользователям (с ограничениями по данным).

Основные сценарии использования:

- просмотр списка попыток прохождения тестов с фильтрацией;
- экспорт результатов в Excel (CSV);
- просмотр детальных результатов попытки (для администраторов).

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/testing.reports/class.php`
- Класс компонента: `SmartPerfTestingReportsComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:testing.reports',
    '',
    []
);
```

### Параметры

Компонент не принимает параметров через `arParams`. Все параметры фильтрации передаются через GET-параметры запроса.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Получение данных запроса:
   - `$request = Context::getCurrent()->getRequest();`
   - `$data = $this->reportService->getReportsData($request->toArray());`
2. Обработка результата:
   - При неуспехе: все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
   - При успехе: данные передаются в `arResult`.
3. Подготовка `arResult`:
   - `$this->arResult['TESTS'] = $data['TESTS'];` — список тестов для фильтра
   - `$this->arResult['ATTEMPTS'] = $data['ATTEMPTS'];` — список попыток
   - `$this->arResult['FILTER'] = $data['FILTER'];` — текущие значения фильтров
   - `$this->arResult['IS_ADMIN'] = $this->reportService->checkAdminPermissions();` — флаг прав администратора
4. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия

`SmartPerfTestingReportsComponent` реализует `Controllerable` и объявляет действия в `configureActions()`:

- `exportExcel` — экспорт результатов в Excel (CSV);
- `getAttemptDetails` — получение детальных результатов попытки.

#### `exportExcelAction($filter = [])`

Вход:

- **`$filter`** — массив параметров фильтрации (test_id, status, external_user_id и т.д.).

Логика:

1. Экспорт данных:
   - `$result = $this->reportService->exportExcel($filter);`
   - Сервис автоматически проверяет права доступа.
2. Обработка ошибок:
   - При неуспехе: возвращается JSON с `status = "error"` и массивом ошибок.
3. Успешный экспорт:
   - Возвращается JSON:
     ```json
     {
       "status": "success",
       "filename": "test_reports_YYYY-MM-DD_HH-ii-ss.csv",
       "content": "<base64-encoded-content>"
     }
     ```

#### `getAttemptDetailsAction($attemptId)`

Вход:

- **`$attemptId`** — идентификатор попытки.

Логика:

1. Получение деталей:
   - `$result = $this->reportService->getAttemptDetails((int)$attemptId);`
   - Сервис автоматически проверяет права доступа.
2. Обработка ошибок:
   - При неуспехе: возвращается JSON с `status = "error"` и массивом ошибок.
3. Успешное получение:
   - Возвращается JSON:
     ```json
     {
       "status": "success",
       "details": [ ... ]
     }
     ```

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\ReportService`
    - `getReportsData(array $requestData)` — получает данные отчетов (включает проверку прав);
    - `exportExcel(array $filterData)` — экспортирует данные в Excel (включает проверку прав);
    - `getAttemptDetails(int $attemptId)` — получает детальные результаты попытки (включает проверку прав);
    - `checkAdminPermissions()` — проверяет права администратора.
- **Bitrix D7**:
  - `Bitrix\Main\Loader`;
  - `Bitrix\Main\Localization\Loc`;
  - `Bitrix\Main\Context`;
  - `Bitrix\Main\Engine\Contract\Controllerable`;
  - `Bitrix\Main\Engine\ActionFilter`.
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, поля, JS-сообщения);
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл;
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message()`.

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`;
  - компонент не продолжает выполнение.
- Нет прав доступа:
  - в `executeComponent()`: выводится ошибка через `ShowError()`;
  - в AJAX-действиях: возвращается JSON с `status = "error"` и сообщением о запрете.
- Ошибки при получении данных:
  - все сообщения приходят из `ReportService` (через `Result::getErrors()` или исключения);
  - выводятся в компоненте (через `ShowError`) или возвращаются в JSON‑ответе.

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка страницы отчетов

1. **Админ, есть попытки**
   - Условие: пользователь — админ; в системе есть попытки прохождения тестов.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['ATTEMPTS']` содержит список попыток;
     - `arResult['IS_ADMIN'] === true`;
     - шаблон отображает таблицу с попытками.

2. **Внешний пользователь, свои попытки**
   - Условие: пользователь — внешний пользователь; есть его попытки.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['ATTEMPTS']` содержит только попытки текущего пользователя;
     - `arResult['IS_ADMIN'] === false`;
     - шаблон отображает таблицу с попытками.

3. **Не авторизован**
   - Условие: пользователь не авторизован.
   - Ожидания:
     - вывод ошибки доступа;
     - шаблон не подключается.

### 6.2. Экспорт в Excel (`exportExcelAction`)

4. **Успешный экспорт**
   - Условие: админ или внешний пользователь, корректные фильтры.
   - Ожидания:
     - ответ JSON: `{"status":"success","filename":"...","content":"..."}`;
     - файл скачивается браузером.

5. **Ошибка доступа при экспорте**
   - Условие: не авторизован, вызов `exportExcelAction`.
   - Ожидания:
     - ответ JSON с `status = "error"` и сообщением о запрете доступа.

### 6.3. Просмотр деталей попытки (`getAttemptDetailsAction`)

6. **Успешное получение деталей**
   - Условие: админ или владелец попытки, корректный `attemptId`.
   - Ожидания:
     - ответ JSON: `{"status":"success","details":[...]}`;
     - детали отображаются в модальном окне.

7. **Ошибка доступа к чужим попыткам**
   - Условие: внешний пользователь пытается получить детали чужой попытки.
   - Ожидания:
     - ответ JSON с `status = "error"` и сообщением о запрете доступа.

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/testing.reports/templates/.default/style.css`.
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`.
  - **Используемые Bitrix UI классы:**
    - `ui-btn`, `ui-btn-primary`, `ui-btn-light-border`, `ui-btn-xs`, `ui-btn-success` — кнопки;
    - `ui-label`, `ui-label-success`, `ui-label-danger`, `ui-label-warning`, `ui-label-light`, `ui-label-fill`, `ui-label-sm` — метки статусов;
  - **Ответственность:**
    - стили для фильтров и таблицы;
    - стили для модальных окон;
    - отступы и выравнивание элементов.

- **JS**
  - Файл: `install/components/smartperftesting/testing.reports/templates/.default/script.js`.
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`.
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM;
      - `BX.ajax.runComponentAction()` — AJAX-запросы к компоненту;
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')` — загрузка расширения кнопок (в `template.php`);
      - `Extension::load('ui.label')` — загрузка расширения меток (в `template.php`);
      - `BX.UI.Notification.Center.notify()` — уведомления;
      - `BX.PopupWindow` — модальные окна;
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md).
  - **Ответственность:**
    - инициализация на `BX.ready`;
    - экспорт в Excel через `exportExcelAction`;
    - загрузка и отображение детальных результатов попытки через `getAttemptDetailsAction`;
    - показ уведомлений через `BX.UI.Notification.Center.notify()`;
    - работа с модальными окнами через `BX.PopupWindow`.
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue).
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.

