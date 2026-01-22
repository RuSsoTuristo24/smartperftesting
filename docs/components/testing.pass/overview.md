# Компонент `smartperftesting:testing.pass`

> **Для AI-ассистентов**: Перед началом работы прочитай `AI_CONTEXT.md` — там краткие инструкции по работе с компонентом.  
> **См. также:** 
> - [INDEX_FOR_LLM.md](../../INDEX_FOR_LLM.md) — главный навигационный индекс документации для LLM
> - [../README.md](../README.md) — общая документация по компонентам
> - [../../DEVELOPMENT.md](../../DEVELOPMENT.md) — полное руководство по разработке

## 1. Назначение

Компонент `smartperftesting:testing.pass` предоставляет интерфейс для прохождения тестов пользователями модуля Smart Performance Testing.  
Компонент работает в двух режимах:
- **Режим прохождения теста** — основной режим, где пользователь отвечает на вопросы теста
- **Режим просмотра результатов** (`IS_RESULTS_MODE=Y`) — отображение всех попыток пользователя

Основные сценарии использования:

- прохождение теста (ответы на вопросы);
- просмотр результатов всех попыток пользователя;
- работа с двумя режимами проверки: `batch` (проверка в конце) и `instant` (мгновенная проверка);
- управление таймером обратного отсчета (если установлена длительность теста), включая режим "штрафного" времени;
- обработка различных типов вопросов: `SINGLE`, `MULTI`, `FREE`.

---

## 2. Точка входа и параметры

### Путь компонента

- PHP‑класс: `install/components/smartperftesting/testing.pass/class.php`
- Класс компонента: `SmartPerfTestingPassComponent`

### Пример подключения

```php
$APPLICATION->IncludeComponent(
    'smartperftesting:testing.pass',
    '',
    [
        'TEST_ID' => $_REQUEST['test_id'] ?? 0,
        'IS_RESULTS_MODE' => $_REQUEST['results'] ?? 'N',
    ]
);
```

### Параметры

- **`TEST_ID`**
  - **Тип**: `int`
  - **Источник по умолчанию**: `={$_REQUEST["test_id"]}`
  - **Назначение**: ID теста для прохождения. Если не указан, берется из GET-параметра `test_id`.
  - **Обязательность**: обязателен для режима прохождения теста

- **`IS_RESULTS_MODE`**
  - **Тип**: `string` (`'Y'` или `'N'`)
  - **Источник по умолчанию**: `'N'`
  - **Назначение**: Режим отображения результатов. Если `'Y'`, компонент показывает все попытки пользователя по всем тестам.

---

## 3. Основной сценарий работы

### 3.1. Выполнение компонента (`executeComponent()`)

#### Режим просмотра результатов (`IS_RESULTS_MODE === 'Y'`)

1. Проверка идентификации пользователя:
   - `$externalUserId = AccessChecker::getExternalUserId();` — получает ID пользователя из сессии через `Application::getInstance()->getSession()`
   - Если `$externalUserId <= 0`, выводится ошибка и шаблон не подключается.
2. Получение всех попыток пользователя:
   - `$serviceResult = $this->testingPassService->getUsersAllAttempts($externalUserId)` — метод сервиса, который получает все завершенные попытки пользователя.
   - При неуспехе: все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`.
3. Подготовка `arResult`:
   - `$this->arResult['USER_ATTEMPTS']` — массив попыток из `$serviceResult->getData()['attempts']`.
   - `$this->arResult['USER_NOT_IDENTIFIED']` — флаг, если пользователь не идентифицирован или произошла ошибка.
4. Подключение шаблона:
   - `$this->includeComponentTemplate();`

#### Режим прохождения теста (`IS_RESULTS_MODE !== 'Y'`)

1. Определение идентификатора теста:
   - `$testId = (int)$this->arParams['TEST_ID'];`
   - Если не задан, берется из GET-параметра `test_id`.
2. Получение начальных данных:
   - `$serviceResult = $this->testingPassService->getInitialData($testId);`
   - При неуспехе:
     - все ошибки из `$serviceResult->getErrors()` выводятся через `ShowError()`;
     - выполнение прекращается.
3. Подготовка `arResult`:
   - `$data = $serviceResult->getData();`
   - `$this->arResult['TEST'] = $data['TEST'];`
   - `$this->arResult['CHECK_MODE'] = $data['CHECK_MODE'];`
   - `$this->arResult['ACTIVE_ATTEMPTS'] = $data['ACTIVE_ATTEMPTS'] ?? [];`
   - `$this->arResult['FINISHED_ATTEMPTS'] = $data['FINISHED_ATTEMPTS'] ?? [];`
   - `$this->arResult['EXTERNAL_USER_ID'] = AccessChecker::getExternalUserId();` — получает ID пользователя из сессии
   - `$this->arResult['IS_ADMIN'] = AccessChecker::isAdmin();`
   - `$this->arResult['SAVE_ADMIN_AI_COMMENT'] = ...` — настройка теста.
4. Проверка валидности `attempt_id` из запроса:
   - Если передан `attempt_id` в GET-параметрах, проверяется, что попытка принадлежит текущему пользователю.
   - Если не принадлежит, выполняется редирект с удалением параметра.
5. Подключение шаблона:
   - `$this->includeComponentTemplate();`

### 3.2. AJAX‑действия

`SmartPerfTestingPassComponent` реализует `Controllerable` и объявляет следующие действия в `configureActions()`:

- `startTest` — начало новой попытки прохождения теста
- `saveAnswer` — сохранение ответа и переход к следующему вопросу
- `checkInstant` — мгновенная проверка ответа (для режима `instant`)
- `skipQuestion` — пропуск вопроса (для режима `instant`)
- `resumeTest` — возобновление прерванной попытки
- `finishTestByTimer` — завершение теста по истечении времени

Все действия не требуют предфильтров (работают для неавторизованных пользователей через внешнюю идентификацию).

#### `startTestAction($externalUserId = null)`

Вход:
- **`$externalUserId`** — ID внешнего пользователя (опционально, берется из сессии, если не передан).

Логика:
1. Определение `$testId` из параметров компонента или GET-запроса.
2. Запуск теста:
   - `$serviceResult = $this->testingPassService->startTest($testId, $externalUserId);`
3. Обработка ошибок:
   - При неуспехе возвращается JSON: `{"status": "error", "errors": [{"message": "..."}]}`
4. Успешный запуск:
   - Возвращается JSON: `{"status": "success", "attempt_id": <int>, "question": {...}, ...}`

#### `saveAnswerAction($attemptId, $questionId, $answer)`

Вход:
- **`$attemptId`** — ID попытки
- **`$questionId`** — ID вопроса
- **`$answer`** — ответ пользователя (тип зависит от типа вопроса)

Логика:
1. Сохранение ответа:
   - `$serviceResult = $this->testingPassService->saveAnswer((int)$attemptId, (int)$questionId, $answer);`
2. Обработка результата:
   - При неуспехе: `{"status": "error", "errors": [...]}`
   - При успехе: `{"status": "success", "next_question": {...}, "is_finished": false}` или `{"status": "success", "is_finished": true, "result": {...}}`

#### `checkInstantAction($attemptId, $questionId, $answer)`

Вход:
- **`$attemptId`** — ID попытки
- **`$questionId`** — ID вопроса
- **`$answer`** — ответ пользователя

Логика:
1. Мгновенная проверка ответа:
   - `$serviceResult = $this->testingPassService->checkInstant((int)$attemptId, (int)$questionId, $answer);`
2. Обработка результата:
   - При неуспехе: `{"status": "error", "errors": [...]}`
   - При успехе: `{"status": "success", "is_correct": true/false, "comment": "...", ...}`

#### `skipQuestionAction($attemptId, $questionId, $lastAnswer = null)`

Вход:
- **`$attemptId`** — ID попытки
- **`$questionId`** — ID вопроса
- **`$lastAnswer`** — последний ответ пользователя (опционально)

Логика:
1. Пропуск вопроса:
   - `$serviceResult = $this->testingPassService->skipQuestion((int)$attemptId, (int)$questionId, $lastAnswer);`
2. Обработка результата аналогична `saveAnswerAction`.

#### `resumeTestAction($attemptId)`

Вход:
- **`$attemptId`** — ID попытки для возобновления

Логика:
1. Возобновление попытки:
   - `$serviceResult = $this->testingPassService->resumeTest((int)$attemptId);`
2. Обработка результата:
   - Если время истекло: `{"status": "success", "is_finished": true, "was_timed_out": true, "result": {...}}`
   - Если можно продолжить: `{"status": "success", "is_finished": false, "question": {...}, ...}`

#### `finishTestByTimerAction($attemptId)`

Вход:
- **`$attemptId`** — ID попытки

Логика:
1. Завершение теста по таймеру:
   - `$serviceResult = $this->testingPassService->finishTestByTimer((int)$attemptId);`
2. Обработка результата:
   - При неуспехе: `{"status": "error", "errors": [...]}`
   - При успехе: `{"status": "success", "is_finished": true, "was_timed_out": true, "result": {...}}`

---

## 4. Зависимости и связанные классы

- **Модуль**: `smartperftesting` (обязателен для работы).
- **Сервисы**:
  - `SmartPerfTesting\Internal\Service\TestingPassService`
    - `getInitialData(int $testId)` — получает начальные данные для страницы
    - `startTest(int $testId, ?string $externalUserId)` — начинает новую попытку
    - `saveAnswer(int $attemptId, int $questionId, $answer)` — сохраняет ответ
    - `checkInstant(int $attemptId, int $questionId, $answer)` — мгновенная проверка
    - `skipQuestion(int $attemptId, int $questionId, $lastAnswer)` — пропуск вопроса
    - `resumeTest(int $attemptId)` — возобновление попытки
    - `finishTestByTimer(int $attemptId)` — завершение по таймеру
    - `getUsersAllAttempts(int $externalUserId)` — получает все завершенные попытки пользователя по всем тестам
  - `SmartPerfTesting\Internal\Service\AuthService` — для проверки пользователя
  - `SmartPerfTesting\Internal\Access\AccessChecker` — для проверки прав администратора
- **ORM-таблицы**:
  - `SmartPerfTesting\Internal\Model\AttemptTable` — для работы с попытками
  - `SmartPerfTesting\Internal\Model\TestTable` — для работы с тестами
- **Bitrix D7**:
  - `Bitrix\Main\Loader`
  - `Bitrix\Main\Localization\Loc`
  - `Bitrix\Main\Engine\Contract\Controllerable`
  - `Bitrix\Main\Context`
  - `Bitrix\Main\Type\DateTime`
- **Локализация**:
  - **Структура lang-файлов** (по стандарту Bitrix):
    - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения)
    - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, поля, JS-сообщения)
  - **Использование**:
    - В PHP: `Loc::getMessage('MESSAGE_CODE')` — автоматически подключает нужный lang-файл
    - В JS: `BX.message['MESSAGE_CODE']` — фразы из `templates/.default/lang/ru/template.php` доступны после загрузки через `$this->IncludeLangFile('', false, true)` и передачи в `BX.message(<?= Json::encode($jsMessages) ?>)`
  - **Используемые фразы**: см. `lang/ru/class.php` и `templates/.default/lang/ru/template.php`

---

## 5. Ошибки и особые случаи

- Модуль не установлен:
  - ошибка: `SMART_PERF_TESTING_MODULE_NOT_INSTALLED`
  - компонент не продолжает выполнение
- Тест не найден или неактивен:
  - ошибка: `SMART_PERF_TESTING_TEST_NOT_FOUND`
  - шаблон не подключается
- Пользователь не идентифицирован (в режиме результатов):
  - ошибка: `SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED`
  - шаблон подключается с флагом `USER_NOT_IDENTIFIED`
- Попытка не найдена или не принадлежит пользователю:
  - при AJAX: возвращается ошибка в JSON
  - при GET-запросе с `attempt_id`: выполняется редирект с удалением параметра
- Время истекло:
  - ошибка: `SMART_PERF_TESTING_TIME_EXPIRED`
  - тест автоматически завершается
- Ошибки при работе с сервисами:
  - все сообщения приходят из `TestingPassService` (`Result::getErrors()`)
  - выводятся в компоненте (через `ShowError`) или возвращаются в JSON‑ответе

---

## 6. Тест‑кейсы / чек‑лист

### 6.1. Режим прохождения теста

1. **Успешное начало теста**
   - Условие: пользователь идентифицирован, тест активен, есть вопросы
   - Ожидания:
     - нет ошибок доступа
     - `arResult['TEST']` содержит данные теста
     - `arResult['ACTIVE_ATTEMPTS']` содержит активные попытки (если есть)
     - шаблон отображает стартовый экран

2. **Начало новой попытки (AJAX)**
   - Условие: пользователь нажал "Начать тестирование"
   - Ожидания:
     - ответ JSON: `{"status": "success", "attempt_id": <id>, "question": {...}}`
     - отображается первый вопрос
     - запускается таймер (если установлена длительность)

3. **Сохранение ответа (режим batch)**
   - Условие: пользователь ответил на вопрос и нажал "Далее"
   - Ожидания:
     - ответ JSON: `{"status": "success", "next_question": {...}}`
     - отображается следующий вопрос

4. **Мгновенная проверка (режим instant)**
   - Условие: пользователь ответил и нажал "Проверить ответ"
   - Ожидания:
     - ответ JSON: `{"status": "success", "is_correct": true/false, "comment": "..."}`
     - отображается результат проверки
     - можно перейти к следующему вопросу или попробовать еще раз

5. **Завершение теста**
   - Условие: все вопросы отвечены
   - Ожидания:
     - ответ JSON: `{"status": "success", "is_finished": true, "result": {...}}`
     - отображаются результаты теста

6. **Завершение по таймеру**
   - Условие: время истекло
   - Ожидания:
     - тест автоматически завершается
     - отображаются результаты

### 6.2. Режим просмотра результатов

7. **Просмотр результатов (идентифицированный пользователь)**
   - Условие: `IS_RESULTS_MODE=Y`, пользователь идентифицирован
   - Ожидания:
     - `arResult['USER_ATTEMPTS']` содержит список попыток
     - отображается таблица с попытками

8. **Просмотр результатов (неидентифицированный пользователь)**
   - Условие: `IS_RESULTS_MODE=Y`, пользователь не идентифицирован
   - Ожидания:
     - выводится ошибка `SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED`
     - отображается сообщение о необходимости авторизации

---

## 7. Фронтенд

- **CSS**
  - Файл: `install/components/smartperftesting/testing.pass/templates/.default/style.css`
  - Подключение: через `Asset::getInstance()->addCss($componentPath . '/style.css');` в `template.php`
  - **Ответственность**:
    - стили для Markdown-разметки вопросов (заголовки, списки, таблицы, блоки кода)
    - стили для сворачиваемых блоков кода (`.code-block-collapsible`, `.code-toggle`)
    - стили для подсветки синтаксиса (Prism.js)
    - адаптивность для мобильных устройств
  - **Примечание**: В шаблоне есть inline-стили для таймера (`<style>`), которые нужно вынести в CSS-файл

- **JS**
  - Файл: `install/components/smartperftesting/testing.pass/templates/.default/script.js`
  - Подключение: через `Asset::getInstance()->addJs($componentPath . '/script.js');` в `template.php` (только в режиме прохождения теста)
  - **Используемые Bitrix библиотеки**:
    - **Core.js:**
      - `BX.ready` — инициализация после загрузки DOM
      - `BX.ajax.runComponentAction()` — AJAX-запросы к компоненту
    - **UI-библиотека:**
      - `Extension::load('ui.buttons')`, `Extension::load('ui.notification')`, `Extension::load('ui.countdown')` и др. — загрузка расширений (в `template.php`)
      - `BX.UI.Notification.Center.notify()` — уведомления
      - **`BX.UI.Countdown`** — стандартный компонент таймера обратного отсчета (см. [документацию Bitrix](https://dev.1c-bitrix.ru/api_d7/bitrix/ui/ui_countdown.php))
        - Используется для отображения оставшегося времени теста
        - Автоматически форматирует время в формате MM:SS
        - Вызывает колбэк `onTimerEnd` при достижении нуля
  - **Ответственность**:
    - инициализация на `BX.ready`
    - управление состоянием теста (объект `SmartTest`)
    - обработка вопросов разных типов (`SINGLE`, `MULTI`, `FREE`)
    - работа с двумя режимами проверки (`batch`, `instant`)
    - управление таймером обратного отсчета через `BX.UI.Countdown`
    - отображение результатов теста
    - AJAX-запросы к компоненту (`startTest`, `saveAnswer`, `checkInstant`, `skipQuestion`, `resumeTest`, `finishTestByTimer`)
  - **Примечание**: 
    - Компонент использует обычный JavaScript (не Vue)
    - Для локализации в JS используется `BX.message('MESSAGE_CODE')` — фразы загружаются через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` в конце шаблона ПЕРЕД подключением `script.js`
    - ✅ Хардкод сообщений в `script.js` заменен на загрузку из lang-файла (см. `changelog.md`)
    - Таймер реализован через стандартный Bitrix UI компонент `ui.countdown` вместо кастомной реализации
    - См. также: 
      - [BITRIX_UI_LIBRARY.md](../BITRIX_UI_LIBRARY.md) — документация по UI-библиотеке и Core.js
      - [LOCALIZATION.md](../LOCALIZATION.md) — документация по локализации

