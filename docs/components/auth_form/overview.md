# Компонент `smartperftesting:auth_form`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:auth_form` предоставляет форму авторизации для внешних пользователей модуля Smart Performance Testing.  
Компонент используется для идентификации пользователей через их внешний ID (ID в Bitrix24) с поддержкой двухфакторной аутентификации и ручной регистрации.

Основные сценарии использования:

- идентификация пользователя по внешнему ID;
- двухфакторная аутентификация (если включена в настройках модуля);
- ручная регистрация пользователя (если данные не найдены в системе);
- отображение статуса авторизованного пользователя;
- выход из системы (logout).

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/auth_form/class.php`
- Класс компонента: `SmartPerfTestingAuthFormComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:auth_form',
    '',
    [],
    $component
);
```

### Параметры

Компонент не имеет параметров. Все данные получаются из сессии и настроек модуля.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

1. Проверка подключения модуля:
   - `Loader::includeModule('smartperftesting')`
   - При неуспехе: вывод ошибки `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, выполнение прекращается.

2. Получение данных формы:
   - `$authService = new AuthService()`
   - `$this->arResult = array_merge($this->arResult, $authService->getAuthFormData())`
   - Метод `getAuthFormData()` возвращает:
     - `IS_USER_IDENTIFIED` — идентифицирован ли пользователь
     - `IDENTIFIED_USER_NAME` — имя идентифицированного пользователя
     - `EXTERNAL_USER_ID` — внешний ID пользователя из сессии
     - `ENABLE_TWO_FACTOR_AUTH` — включена ли двухфакторная аутентификация
     - `IS_ADMIN` — является ли текущий пользователь администратором модуля

3. Обработка ошибок:
   - При `AuthException`: вывод ошибки через `ShowError()`, заполнение `arResult` значениями по умолчанию
   - При общих исключениях: вывод общей ошибки, заполнение `arResult` значениями по умолчанию

4. Подключение шаблона:
   - `$this->includeComponentTemplate()`

### 3.2. AJAX‑действия

Компонент не реализует собственные AJAX‑действия через `Controllerable`.  
Вместо этого используется контроллер `SmartPerfTesting\Infrastructure\Controller\Auth` со следующими действиями:

- **`identifyUser`** — идентификация пользователя по внешнему ID
- **`checkAuthCode`** — проверка кода двухфакторной аутентификации
- **`saveManualUserData`** — сохранение данных пользователя при ручной регистрации
- **`logout`** — выход из системы
- **`generateNewCode`** — генерация нового кода двухфакторной аутентификации

Все AJAX‑запросы выполняются через `BX.ajax.runAction('smartperftesting.Auth.*')` из JavaScript.

**Формат действия**: `'smartperftesting.Auth.<actionName>'`, где:
- `smartperftesting` — имя модуля
- `Auth` — имя контроллера (класс `Auth` без суффикса Controller, с заглавной буквы)
- `<actionName>` — имя действия без суффикса Action (например, `identifyUserAction` → `identifyUser`)

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\AuthService`
    - `getAuthFormData()` — получает данные для формы авторизации
- **Контроллеры**:
  - `SmartPerfTesting\Infrastructure\Controller\Auth` — обработка AJAX‑запросов авторизации
- **Классы доступа**:
  - `SmartPerfTesting\Internal\Access\AccessChecker` — проверка прав администратора
- **Исключения**:
  - `SmartPerfTesting\Internal\Exception\AuthException` — исключения авторизации
- **Bitrix D7**:
  - `Bitrix\Main\Loader`
  - `Bitrix\Main\Localization\Loc`
  - `Bitrix\Main\Config\Option` (используется в сервисе, не в компоненте)
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения)
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, поля, JS-сообщения)
  - **Используемые фразы**:
    - В `lang/ru/class.php`: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`, `SMART_PERF_TESTING_GENERAL_ERROR`
    - В `templates/.default/lang/ru/template.php`: все тексты интерфейса (заголовки, поля, кнопки, JS-сообщения)

---

## 5. Ошибки и особые случаи

- **Модуль не установлен**:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`
  - компонент не продолжает выполнение.
- **Ошибки при получении данных формы**:
  - при `AuthException`: вывод сообщения ошибки через `ShowError()`
  - при общих исключениях: вывод общей ошибки `SMART_PERF_TESTING_GENERAL_ERROR`
  - в обоих случаях: заполнение `arResult` значениями по умолчанию для отображения формы
- **Пользователь не идентифицирован**:
  - `IS_USER_IDENTIFIED = false`
  - отображается форма ввода внешнего ID
- **Пользователь идентифицирован**:
  - `IS_USER_IDENTIFIED = true`
  - отображается приветствие и кнопка выхода

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Загрузка формы авторизации

1. **Неавторизованный пользователь**
   - Условие: пользователь не идентифицирован (нет данных в сессии).
   - Ожидания:
     - нет ошибок доступа
     - `arResult['IS_USER_IDENTIFIED'] === false`
     - шаблон отображает форму ввода внешнего ID
     - если включена 2FA, отображается секция для ввода кода (скрыта до идентификации)

2. **Авторизованный пользователь**
   - Условие: пользователь идентифицирован (есть данные в сессии).
   - Ожидания:
     - нет ошибок доступа
     - `arResult['IS_USER_IDENTIFIED'] === true`
     - `arResult['IDENTIFIED_USER_NAME']` содержит имя пользователя
     - шаблон отображает приветствие и кнопку выхода

3. **Ошибка при получении данных**
   - Условие: `AuthService::getAuthFormData()` выбрасывает исключение.
   - Ожидания:
     - вывод ошибки через `ShowError()`
     - `arResult` заполнен значениями по умолчанию
     - шаблон отображает форму (для возможности повторной попытки)

### 6.2. AJAX‑действия (через контроллер `Auth`)

4. **Успешная идентификация без 2FA**
   - Условие: пользователь найден, 2FA отключена.
   - Ожидания:
     - ответ JSON: `{"status":"success", "is_user_identified": true, ...}`
     - перезагрузка страницы
     - после перезагрузки отображается приветствие

5. **Успешная идентификация с 2FA**
   - Условие: пользователь найден, 2FA включена.
   - Ожидания:
     - ответ JSON: `{"status":"success", "enable_two_factor_auth": true, ...}`
     - отображается форма ввода кода
     - код отправлен в чат пользователя

6. **Ошибка идентификации (пользователь не найден)**
   - Условие: пользователь не найден в системе.
   - Ожидания:
     - ответ JSON: `{"status":"error", "errors": [...], "manual_input_required": true}`
     - отображается форма ручной регистрации
     - уведомление о необходимости ручной регистрации

7. **Проверка кода 2FA**
   - Условие: пользователь ввёл код из чата.
   - Ожидания:
     - при правильном коде: ответ JSON с `status: "success"`
     - перезагрузка страницы
     - после перезагрузки отображается приветствие
     - при неправильном коде: ответ JSON с ошибкой, уведомление об ошибке

8. **Выход из системы**
   - Условие: пользователь нажал кнопку "Выйти".
   - Ожидания:
     - ответ JSON: `{"status":"success"}`
     - перезагрузка страницы
     - после перезагрузки отображается форма авторизации

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/auth_form/templates/.default/style.css`
  - Подключение: через `Asset::getInstance()->addCss($templateFolder . '/style.css');` в `template.php`
  - **Ответственность:**
    - стилизация карточки авторизации (`.smart-perf-testing-auth-form`)
    - оформление форм (`.spt-auth-form`, `.spt-2fa-form`, `.spt-manual-register-form`)
    - стилизация кнопок (`.spt-identify-button`, `.spt-check-code-button`, `.spt-logout-button` и др.)
    - стилизация уведомлений (классы для Bitrix UI Notification)

- **JS**
  - Файл: `install/components/smartperftesting/auth_form/templates/.default/script.js`
  - Подключение: через `Asset::getInstance()->addJs($templateFolder . '/script.js');` в `template.php`
  - **Используемые Bitrix библиотеки:**
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM
      - `BX.ajax.runAction()` — AJAX‑запросы к контроллеру `Auth` (см. [документацию Bitrix AJAX](https://dev.1c-bitrix.ru/api_d7/bitrix/main/engine/controller/ajax.php))
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')` — загрузка расширения кнопок (в `template.php`)
      - `BX.UI.Notification.Center.notify()` — уведомления (см. [документацию Bitrix UI](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php))
  - **Ответственность:**
    - инициализация на `BX.ready`
    - обработка отправки формы идентификации (`.spt-auth-form`)
    - обработка формы 2FA (`.spt-2fa-form`)
    - обработка формы ручной регистрации (`.spt-manual-register-form`)
    - обработка кнопки выхода (`.spt-logout-button`)
    - обработка кнопки генерации нового кода (`.spt-generate-new-code-button`)
    - показ/скрытие секций формы в зависимости от ответов AJAX
    - показ уведомлений через `BX.UI.Notification.Center.notify()`
    - перезагрузка страницы после успешной авторизации
  - **Примечание:** 
    - Компонент использует обычный JavaScript (не Vue). Для Vue-компонентов см. документацию по `$Bitrix.*` API.
    - Для локализации в JS используется `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона.
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js
      - [UI-библиотека Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/index.php) — официальная документация
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации

---

## 8. Статус рефакторинга

### Выполненные улучшения

1. **Бэкенд:**
   - ✅ Добавлены строгие типы возвращаемых значений методов
   - ✅ Добавлен PHPDoc к классу и методам
   - ✅ Улучшена обработка ошибок (вынесена в отдельный метод `setDefaultFormData()`)
   - ✅ Убрано прямое использование `Option::get()` из основного кода компонента
   - ✅ Создан lang-файл `lang/ru/class.php` для сообщений класса компонента

2. **Фронтенд:**
   - ✅ JavaScript вынесен из шаблона в отдельный файл `script.js`
   - ✅ JS и CSS подключаются через `Asset::getInstance()`
   - ✅ Улучшена структура JavaScript-кода (разделение на функции)
   - ✅ Оптимизирована инициализация библиотек Bitrix в шаблоне

3. **Документация:**
   - ✅ Создана полная техническая документация (`overview.md`, `AI_CONTEXT.md`, `plan.md`, `changelog.md`)
   - ✅ Документация соответствует стандартам модуля

### Оставшиеся задачи

См. `plan.md` для детального плана работ. Основные оставшиеся задачи:
- Написание тестов для компонента и сервиса
- Рассмотрение перевода `AuthService::getAuthFormData()` на использование `Result` вместо массива (требует изменения сервиса)

---

**Последнее обновление**: 2025-01-XX  
**Версия компонента**: Рефакторинг завершён (этапы 1, 3, 4)

