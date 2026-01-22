# Компонент `smartperftesting:testing.list`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:testing.list` предоставляет интерфейс для отображения списка доступных тестов и идентификации пользователей.  
Доступен всем пользователям (включая неавторизованных для просмотра списка тестов).

Основные сценарии использования:

- просмотр списка активных тестов;
- идентификация пользователя (с поддержкой двухфакторной аутентификации);
- просмотр статистики по пройденным тестам (для идентифицированных пользователей);
- переход к прохождению теста;
- управление тестами (для администраторов).

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/testing.list/class.php`
- Класс компонента: `TestingListComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:testing.list',
    '',
    []
);
```

### Параметры

Компонент не требует параметров.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Проверка установки модуля:
   - `Loader::includeModule('smartperftesting')`, при ошибке выводится `SMART_PERF_TESTING_MODULE_NOT_INSTALLED` и выполнение прекращается.
2. Получение настроек:
   - `$this->arResult['ENABLE_TWO_FACTOR_AUTH'] = Option::get('smartperftesting', 'enable_two_factor_auth', 'N') === 'Y';`
3. Получение статуса идентификации пользователя:
   - `$authService->getIdentifiedUserStatusAndData()` возвращает:
     - `IS_USER_IDENTIFIED` — идентифицирован ли пользователь;
     - `IDENTIFIED_USER_NAME` — имя пользователя;
     - `EXTERNAL_USER_ID` — ID внешнего пользователя.
4. Получение списка тестов:
   - `$this->testListService->getTestList($this->arResult['EXTERNAL_USER_ID'])` возвращает `Result` с массивом `TESTS`;
   - При ошибке:
     - все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
     - выполнение прекращается.
5. Подготовка `arResult`:
   - `$this->arResult['TESTS'] = $data['TESTS'];` — массив тестов с опциональной статистикой пользователя;
   - `$this->arResult['IS_ADMIN'] = AccessChecker::isAdmin();` — флаг прав администратора.
6. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия

Компонент не реализует собственные AJAX-действия через `Controllerable`.  
AJAX-действия аутентификации обрабатываются через контроллер `SmartPerfTesting\Infrastructure\Controller\Auth` со следующими действиями:

- **`identifyUser`** — идентификация пользователя по внешнему ID
- **`checkAuthCode`** — проверка кода двухфакторной аутентификации
- **`saveManualUserData`** — сохранение данных пользователя при ручной регистрации
- **`logout`** — выход из системы
- **`generateNewCode`** — генерация нового кода двухфакторной аутентификации
- **`completeIdentification`** — завершение идентификации пользователя используя токен

Все AJAX‑запросы выполняются через `BX.ajax.runAction('smartperftesting.Auth.*')` из JavaScript.

**Формат действия**: `'smartperftesting.Auth.<actionName>'`, где:
- `smartperftesting` — имя модуля
- `Auth` — имя контроллера (класс `Auth` без суффикса Controller, с заглавной буквы)
- `<actionName>` — имя действия без суффикса Action (например, `identifyUserAction` → `identifyUser`)

Подробное описание действий см. в документации компонента `auth_form`:
- [overview.md](../auth_form/overview.md) — техническое описание
- [AI_CONTEXT.md](../auth_form/AI_CONTEXT.md) — инструкции для AI

Логика:

1. Проверка установки модуля.
2. Вызов сервиса:
   - `$authService->saveManualUserData((int)$externalId, $name, $lastName, $email)`
3. Обработка результата:
   - Сервис автоматически управляет сессией при успешном сохранении данных;
   - `EXTERNAL_USER_ID` сохраняется в сессию автоматически.
4. Обработка ошибок:
   - При `AuthException`: возвращается JSON с `status = "error"` и сообщением из исключения;
   - При общем исключении: возвращается JSON с общим сообщением об ошибке.

#### `logoutUserAction()`

Вход:

- Параметров нет.

Логика:

1. Проверка установки модуля.
2. Вызов сервиса:
   - `$authService->clearSession()` — очищает сессию и логирует выход.
3. Возврат JSON:
   ```json
   {
     "status": "success"
   }
   ```

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\TestListService`
    - `getTestList(?int $externalUserId): Result` — возвращает список активных тестов с опциональной статистикой пользователя;
      - **Логика определения статуса теста:**
        - Статус "Пройден" (`PASSED`) устанавливается, если у пользователя была хотя бы одна успешная попытка (`STATUS = 'COMPLETED'`) за последние **3 месяца**;
        - Если последняя успешная попытка была более 3 месяцев назад, статус сбрасывается на "Не пройден" (`NOT_PASSED`);
        - Максимальный балл (`MAX_USER_SCORE`) берется из всех завершенных попыток (независимо от срока давности);
        - Если попыток не было, `USER_STATUS = null` и отображается сообщение "Вы еще не проходили этот тест.";
  - `SmartPerfTesting\Internal\Service\AuthService`
    - `getIdentifiedUserStatusAndData(): array` — возвращает статус идентификации и данные пользователя;
- **Контроллеры**:
  - `SmartPerfTesting\Infrastructure\Controller\Auth` — обработка AJAX-запросов аутентификации (используется из JavaScript через `BX.ajax.runAction('smartperftesting.Auth.*')`);
  - `SmartPerfTesting\Internal\Access\AccessChecker`
    - `isAdmin()` (статический метод проверки прав).
- **Bitrix D7**:
  - `Bitrix\Main\Loader`;
  - `Bitrix\Main\Localization\Loc`;
  - `Bitrix\Main\Engine\Contract\Controllerable`;
  - `Bitrix\Main\Config\Option`;
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, JS-сообщения);
    - `lang/ru/.parameters.php` — фразы для параметров компонента (если есть).
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл;
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message(<?= Json::encode($jsMessages) ?>)`.
  - **Используемые фразы**:
    - В `lang/ru/class.php`: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, `SMART_PERF_TESTING_GENERAL_ERROR`;
    - В `templates/.default/lang/ru/template.php`: все тексты интерфейса (заголовки, кнопки, сообщения, JS-уведомления).

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`;
  - компонент не продолжает выполнение.
- Ошибки при получении списка тестов:
  - все сообщения приходят из `TestListService` (`Result::getErrors()`);
  - выводятся через `ShowError()`.
- Ошибки аутентификации:
  - все сообщения приходят из `AuthService` (исключения `AuthException`);
  - возвращаются в JSON‑ответе AJAX-действий.
- Общие ошибки в AJAX-действиях:
  - возвращается JSON с `status = "error"` и сообщением `SMART_PERF_TESTING_GENERAL_ERROR`.

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка списка тестов

1. **Неавторизованный пользователь**
   - Условие: пользователь не идентифицирован.
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['IS_USER_IDENTIFIED'] === false`;
     - `arResult['TESTS']` содержит список активных тестов без статистики пользователя;
     - шаблон отображает список тестов.

2. **Идентифицированный пользователь**
   - Условие: пользователь идентифицирован (`EXTERNAL_USER_ID` в сессии).
   - Ожидания:
     - нет ошибок доступа;
     - `arResult['IS_USER_IDENTIFIED'] === true`;
     - `arResult['IDENTIFIED_USER_NAME']` содержит имя пользователя;
     - `arResult['TESTS']` содержит список тестов со статистикой пользователя (статус прохождения, лучший результат);
     - шаблон отображает приветствие и статистику.

3. **Администратор**
   - Условие: пользователь является администратором.
   - Ожидания:
     - `arResult['IS_ADMIN'] === true`;
     - шаблон отображает дополнительные кнопки управления тестами.

4. **Нет активных тестов**
   - Условие: в системе нет активных тестов.
   - Ожидания:
     - `arResult['TESTS']` — пустой массив;
     - шаблон отображает сообщение "Тесты еще не созданы.".

### 6.2. AJAX-действия

5. **Успешная идентификация без 2FA**
   - Условие: 2FA выключена, корректный `$externalId`.
   - Ожидания:
     - ответ JSON: `{"status":"success","user":{...}}`;
     - `EXTERNAL_USER_ID` сохранен в сессии;
     - страница обновляется или пользователь видит приветствие.

6. **Успешная идентификация с 2FA**
   - Условие: 2FA включена, корректный `$externalId`.
   - Ожидания:
     - ответ JSON: `{"status":"success","code_sent":true}`;
     - код отправлен пользователю;
     - отображается форма ввода кода.

7. **Проверка кода 2FA**
   - Условие: корректный `$externalId` и `$code`.
   - Ожидания:
     - ответ JSON: `{"status":"success","user":{...}}`;
     - `EXTERNAL_USER_ID` сохранен в сессии;
     - пользователь идентифицирован.

8. **Ошибка при идентификации**
   - Условие: некорректный `$externalId` или ошибка сервиса.
   - Ожидания:
     - ответ JSON: `{"status":"error","errors":[{"message":"..."}]}`;
     - `EXTERNAL_USER_ID` не сохраняется в сессии.

9. **Сохранение данных пользователя вручную**
   - Условие: корректные данные пользователя.
   - Ожидания:
     - ответ JSON: `{"status":"success","user":{...}}`;
     - `EXTERNAL_USER_ID` сохранен в сессии;
     - пользователь идентифицирован.

10. **Выход пользователя**
    - Условие: пользователь идентифицирован.
    - Ожидания:
      - ответ JSON: `{"status":"success"}`;
      - `EXTERNAL_USER_ID` удален из сессии;
      - пользователь видит форму идентификации.

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/testing.list/templates/.default/style.css` (если создан).
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`.
  - **Используемые Bitrix UI классы:**
    - `ui-btn`, `ui-btn-light-border`, `ui-btn-success`, `ui-btn-primary`, `ui-btn-block`, `ui-btn-xs` — кнопки;
    - `ui-box`, `ui-box-content`, `ui-box-header`, `ui-box-body`, `ui-box-footer` — карточки тестов;
    - `ui-alert`, `ui-alert-info`, `ui-alert-icon-info` — информационные сообщения;
    - `ui-btn-group`, `ui-btn-group-block` — группы кнопок;
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) и [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php).
  - **Ответственность:**
    - стилизация списка тестов (карточки, отступы);
    - оформление кнопок и групп кнопок;
    - адаптивная вёрстка для разных размеров экрана.

- **JS**
  - Файл: `install/components/smartperftesting/testing.list/templates/.default/script.js` (если создан).
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`.
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM;
      - `BX.ajax.runComponentAction` — AJAX-запросы к компоненту (см. [документацию Bitrix AJAX](https://dev.1c-bitrix.ru/api_d7/bitrix/main/engine/controller/ajax.php));
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')`, `Extension::load('ui.alerts')`, `Extension::load('ui.notification')` — загрузка расширений (в `template.php`);
      - `BX.UI.Notification.Center.notify()` — уведомления (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php));
    - **Подробнее:** см. [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md).
  - **Ответственность:**
    - инициализация на `BX.ready` (если требуется);
    - обработка AJAX-запросов для идентификации пользователя (если логика вынесена из шаблона);
    - показ уведомлений через `BX.UI.Notification.Center.notify()`.
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue). Для Vue-компонентов см. документацию по `$Bitrix.*` API.
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js;
      - [UI-библиотека Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php) — официальная документация;
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации.

