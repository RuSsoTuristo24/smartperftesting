# План рефакторинга компонента testing.pass

> **Цель**: Устранение замечаний по безопасности, оптимизации и чистоте кода  
> **Дата начала**: 2025-01-XX  
> **Статус**: В работе

> **Важно**: Перед началом реализации **обязательно ознакомьтесь** с документацией:
> - [LOCALIZATION.md](../../LOCALIZATION.md) — правила работы с локализацией
> - [DEVELOPMENT.md](../../../DEVELOPMENT.md) — правила разработки и стиль кода (PSR-12)

## Содержание

1. [Безопасность](#безопасность)
2. [Race Condition (состояние гонки)](#race-condition-состояние-гонки)
3. [Оптимизация и кэширование](#оптимизация-и-кэширование)
4. [Оптимизация AJAX-ответов](#оптимизация-ajax-ответов)
5. [Рефакторинг архитектуры](#рефакторинг-архитектуры)
6. [Чистота кода](#чистота-кода)
7. [Changelog](#changelog)

---

## Безопасность

### ✅ Статус: Уже реализовано

**Проверка владения попыткой** уже реализована через метод `TestingPassService::validateAttemptAccess()`:

- ✅ Используется во всех критических методах:
  - `saveAnswer()`
  - `checkInstant()`
  - `finishTestEarly()`
  - `getQuestionStatuses()`
  - `skipQuestion()`
  - `resumeTest()`
  - `finishTestByTimer()`
  - `openQuestion()`
  - `skipToQuestion()`

**Действие**: Проверить, что все методы, принимающие `attemptId`, используют `validateAttemptAccess()`.

---

## Race Condition (состояние гонки)

### 📋 Задача

Предотвратить возможность двойного сохранения ответа при быстрых кликах на кнопку "Далее".

**Выбранный вариант**: **Вариант А** - Блокировка на фронтенде

### План реализации

#### 1. Блокировка на фронтенде (JavaScript)

**Файл**: `templates/.default/script.js` (или аналогичный)

**Изменения**:
- [ ] Добавить флаг `isProcessing` для отслеживания состояния обработки
- [ ] Disable кнопок "Далее", "Проверить", "Пропустить" перед отправкой AJAX-запроса
- [ ] Показывать индикатор загрузки (spinner/overlay)
- [ ] Восстанавливать состояние кнопок после получения ответа (success/error)
- [ ] Обрабатывать ошибки с восстановлением UI

**Примерный код**:
```javascript
// В классе SmartTest или аналогичном
saveAnswer(answer) {
    if (this.isProcessing) {
        return; // Предотвращаем двойную отправку
    }
    
    this.isProcessing = true;
    this.disableButtons(true);
    this.showLoader(true);
    
    BX.ajax.runAction('smartperftesting.testing.pass.saveAnswer', {
        data: { /* ... */ },
        onsuccess: (response) => {
            // Обработка успешного ответа
            this.isProcessing = false;
            this.disableButtons(false);
            this.showLoader(false);
        },
        onfailure: (response) => {
            // Обработка ошибки
            this.isProcessing = false;
            this.disableButtons(false);
            this.showLoader(false);
        }
    });
}

---

## Оптимизация и кэширование

### 📋 Задача

Кэшировать структуру теста (вопросы + варианты ответов) для снижения нагрузки на БД.

### План реализации

#### 1. Кэширование структуры теста

**Файл**: `lib/Internal/Service/TestingPassService.php`

**Методы для изменения**:
- `startTest()` - использует `getNextQuestion()`, который запрашивает вопросы
- `getNextQuestion()` - получает вопросы и варианты ответов
- `getNextAvailableQuestion()` - аналогично

**Создать новый метод**: `getTestStructure(int $testId): array`

**Изменения**:
- [ ] Создать метод `getTestStructure($testId)` с использованием `Bitrix\Main\Data\Cache`
- [ ] Кэшировать:
  - Список вопросов с полями (ID, TEXT, TYPE, IMAGE_ID, SORT, POINTS)
  - Для каждого вопроса - список вариантов ответов (для SINGLE/MULTI)
- [ ] Тег кэша: `smartperftesting_test_structure_{testId}`
- [ ] Время жизни кэша: 1 месяц (вопросы меняются редко)
- [ ] Использовать tagged cache для возможности сброса при обновлении теста

**Примерный код**:
```php
private function getTestStructure(int $testId): array
{
    $cache = Cache::createInstance();
    $cacheId = 'test_structure_' . $testId;
    $cacheDir = '/smartperftesting/test_structure/';
    $cacheTtl = 3600;
    
    if ($cache->startDataCache($cacheTtl, $cacheId, $cacheDir))
    {
        // Получаем вопросы
        $questions = QuestionTable::getList([
            'filter' => ['TEST_ID' => $testId],
            'order' => ['SORT' => 'ASC'],
            'select' => ['ID', 'TEXT', 'TYPE', 'IMAGE_ID', 'SORT', 'POINTS']
        ])->fetchAll();
        
        // Для каждого вопроса получаем варианты ответов (если SINGLE/MULTI)
        foreach ($questions as &$question)
        {
            if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
            {
                $question['OPTIONS'] = OptionTable::getList([
                    'filter' => ['QUESTION_ID' => $question['ID']],
                    'order' => ['SORT' => 'ASC'],
                    'select' => ['ID', 'TEXT', 'IS_CORRECT']
                ])->fetchAll();
            }
        }
        
        $cache->endDataCache([
            'questions' => $questions
        ]);
    }
    else
    {
        $vars = $cache->getVars();
        $questions = $vars['questions'];
    }
    
    return $questions;
}
```

#### 2. Инвалидация кэша

**Файл**: `lib/Internal/Service/TestService.php`

**Метод**: `saveTest()`

**Изменения**:
- [ ] После сохранения теста (add/update) сбросить кэш структуры через `Cache::clearCache()` с тегом
- [ ] Также сбрасывать кэш при удалении теста

**Примерный код**:
```php
// В TestService::saveTest() после успешного сохранения
$cache = Cache::createInstance();
$cache->clean('test_structure_' . $testId, '/smartperftesting/test_structure/');
// Или через tagged cache
$taggedCache = Application::getInstance()->getTaggedCache();
$taggedCache->clearByTag('smartperftesting_test_structure_' . $testId);
```

---

## Оптимизация AJAX-ответов

### 📋 Задача

Уменьшить размер AJAX-ответов, убрав полный массив `statuses` из `saveAnswerAction`.

**Текущая ситуация**: Метод `saveAnswerAction()` возвращает полный массив статусов всех вопросов, что избыточно при большом количестве вопросов (100+).

### План реализации

#### 1. Изменение ответа `saveAnswerAction()`

**Файл**: `lib/Internal/Service/TestingPassService.php`

**Метод**: `saveAnswer()`

**Изменения**:
- [ ] Убрать `statuses` из возвращаемых данных в `saveAnswer()`
- [ ] Оставить только:
  - `next_question` - следующий вопрос (если есть)
  - `is_finished` - флаг завершения теста
  - `result` - результаты теста (если завершен)
  - Опционально: `current_question_id` - ID текущего обработанного вопроса (для обновления на фронтенде)

**Файл**: `install/components/smartperftesting/testing.pass/class.php`

**Метод**: `saveAnswerAction()`

**Изменения**:
- [ ] Проверить, что фронтенд не зависит от `statuses` в ответе
- [ ] При необходимости добавить отдельный вызов `getQuestionStatusesAction()` только при необходимости

#### 2. Обновление фронтенда (JavaScript)

**Файл**: `templates/.default/script.js` (или аналогичный)

**Изменения**:
- [ ] Убрать использование `statuses` из ответа `saveAnswer`
- [ ] Обновлять статусы локально на основе текущего вопроса:
  - При успешном сохранении: текущий вопрос → ANSWERED
  - Если есть `next_question`: следующий вопрос → IN_PROGRESS
- [ ] Использовать отдельный вызов `getQuestionStatuses()` только при необходимости (например, при загрузке страницы)

**Проверка логики**:
- ✅ Статусы нужны для отображения прогресс-бара и навигации по вопросам
- ✅ Можно обновлять локально на основе известных данных (текущий вопрос → ANSWERED, следующий → IN_PROGRESS)
- ⚠️ При пропуске вопросов или других операциях может потребоваться полное обновление статусов

**Решение**: 
- В `saveAnswer` возвращать минимальный набор данных
- Обновлять статусы локально на фронтенде
- При необходимости делать отдельный запрос `getQuestionStatuses()` (например, при открытии страницы или при переключении вопросов)

---

## Рефакторинг архитектуры

### 1. Обработка ошибок в компоненте

**Файл**: `install/components/smartperftesting/testing.pass/class.php`

**Проблема**: Дублирование обработки ошибок в каждом AJAX-действии.

**План**:
- [ ] Создать метод-обертку `executeAjaxAction(callable $action): array`
- [ ] Метод обрабатывает try-catch и форматирование ошибок
- [ ] Использовать обертку во всех AJAX-действиях

**Примерный код**:
```php
private function executeAjaxAction(callable $action): array
{
    try
    {
        $result = $action();
        
        if ($result instanceof Result)
        {
            if (!$result->isSuccess())
            {
                return [
                    'status' => 'error',
                    'errors' => $this->formatErrorsForAjax($result),
                ];
            }
            
            return ['status' => 'success'] + $result->getData();
        }
        
        return ['status' => 'success'] + $result;
    }
    catch (\Exception $e)
    {
        return [
            'status' => 'error',
            'errors' => [['message' => $e->getMessage()]],
        ];
    }
}

// Использование:
public function saveAnswerAction(int $attemptId, int $questionId, $answer): array
{
    return $this->executeAjaxAction(function() use ($attemptId, $questionId, $answer) {
        return $this->testingPassService->saveAnswer($attemptId, $questionId, $answer);
    });
}
```

### 2. Оптимизация AccessChecker::getExternalUserId()

**Файл**: `lib/Internal/Access/AccessChecker.php`

**Проблема**: Множественные вызовы `getExternalUserId()` в одном запросе.

**План**:
- [ ] Добавить static свойство `$currentExternalId` для кэширования значения в рамках одного запроса
- [ ] При первом вызове вычислять значение и сохранять в свойство
- [ ] Возвращать кэшированное значение при последующих вызовах

**Примерный код**:
```php
private static ?int $currentExternalId = null;

public static function getExternalUserId(): int
{
    if (self::$currentExternalId !== null)
    {
        return self::$currentExternalId;
    }
    
    // ... существующая логика получения externalUserId ...
    
    self::$currentExternalId = $externalUserId;
    return $externalUserId;
}

// Метод для сброса кэша (если нужно, например, при logout)
public static function resetExternalUserId(): void
{
    self::$currentExternalId = null;
}
```

### 3. Разделение шаблонов

**Статус**: ⏸️ Отложено (требует больше времени)

---

## Чистота кода

### 1. Соответствие стандарту PSR-12

**Цель**: Проверить и привести весь код к стандарту PSR-12 согласно `docs/DEVELOPMENT.md`.

**Правила PSR-12 для PHP**:

#### Стиль форматирования:
- **Namespaces и импорты**: Один `use` на объявление. Не использовать алиасы (`as`) для разрешения конфликтов имен
- **Структуры**: Открывающая фигурная скобка `{` для классов и методов на новой строке. Для управляющих конструкций (`if`, `foreach`, `while` и т.д.) — также на новой строке
- **Классы**: Используйте `UpperCamelCase`. `extends` и `implements` на той же строке, что и имя класса
- **Методы и функции**: Имя в `lowerCamelCase`. Пробел после ключевых слов управляющих конструкций (`if`, `while`), но не после имен функций и методов
- **Переменные**: Имя в `lowerCamelCase`
- **Константы**: `UPPER_CASE_WITH_UNDERSCORES`

#### Практики:
- **Массивы**: Используйте короткий синтаксис `[]`. В многострочных массивах обязательная запятая в конце
- **Строки**: Одинарные кавычки для простых строк, двойные для интерполяции
- **Сравнение**: Используйте строгое сравнение (`===`, `!==`)
- **Шаблоны (HTML)**: Используйте альтернативный синтаксис для управляющих конструкций (`if: ... endif;`) и короткий тег вывода `<?= ... ?>`
- **Цепочки вызовов**: При переносе на новую строку оператор `->` должен быть в начале строки
- **Типизация**: Строгая типизация аргументов и возвращаемых значений методов, PHPDoc для документирования типов
- **PHPDoc**: Обязателен для всех публичных методов и классов

#### Пример правильного форматирования:
```php
<?php

namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Result;

/**
 * Описание класса
 */
class MyService
{
    /**
     * Описание метода
     *
     * @param int $id ID записи
     * @return Result
     */
    public function getItem(int $id): Result
    {
        $result = new Result();
        
        if ($id <= 0)
        {
            return $result->addError(new Error('Invalid ID'));
        }
        
        // ... логика
        
        return $result;
    }
}
```

**План проверки**:
- [ ] Проверить форматирование всех файлов, которые будут изменяться в рамках рефакторинга
- [ ] Убедиться, что открывающие фигурные скобки `{` находятся на новой строке для классов, методов и управляющих конструкций
- [ ] Проверить использование строгого сравнения (`===`, `!==`)
- [ ] Проверить наличие PHPDoc для всех публичных методов
- [ ] Проверить типизацию аргументов и возвращаемых значений
- [ ] Убедиться, что используются короткие массивы `[]`
- [ ] Проверить правильность использования кавычек (одинарные для простых строк, двойные для интерполяции)

**Файлы для проверки**:
- `lib/Internal/Service/TestingPassService.php`
- `lib/Internal/Access/AccessChecker.php`
- `install/components/smartperftesting/testing.pass/class.php`
- Все другие файлы, которые будут изменяться в рамках рефакторинга

### 2. Замена $_SESSION на Application::getSession()

**Файлы для проверки**:
- `lib/Internal/Service/AuthService.php`
- `lib/Internal/Service/TestingPassService.php`
- Все другие сервисы и компоненты, использующие `$_SESSION`

**План**:
- [ ] Найти все использования `$_SESSION` через grep
- [ ] Заменить на `Application::getInstance()->getSession()`
- [ ] Проверить, что логика работы с сессией сохранена
- [ ] Убедиться, что нет смешивания `$_SESSION` и `Application::getSession()`

**Поиск использования**:
```bash
grep -r "\$_SESSION" local/modules/smartperftesting/
```

### 3. Локализация JavaScript-строк

**Файлы для изменения**:
- `templates/.default/script.js` (или аналогичный)
- `templates/.default/template.php` - для загрузки lang-файлов

**План**:
- [ ] Найти все хардкод-строки в JavaScript (например, "Тест завершен!", "Неотвеченные вопросы будут засчитаны...")
- [ ] Добавить фразы в `templates/.default/lang/ru/template.php`
- [ ] Загрузить фразы в шаблоне через `BX.message()` ПЕРЕД подключением `script.js`
- [ ] Заменить хардкод на `BX.message('MESSAGE_CODE')` с fallback

**Примерный формат**:
```php
// В templates/.default/lang/ru/template.php
$MESS['SMART_TEST_COMPLETED'] = 'Тест завершен!';
$MESS['SMART_TEST_UNANSWERED_WILL_BE_MARKED'] = 'Неотвеченные вопросы будут засчитаны как неверные.';
```

**В template.php** (перед подключением script.js):
```php
<?php
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

Loc::loadMessages(__FILE__);

// Загружаем языковые файлы для JavaScript
$jsMessages = $this->IncludeLangFile('', false, true);

// Фильтруем по префиксу
$filteredMessages = [];
if (is_array($jsMessages))
{
    foreach ($jsMessages as $key => $value)
    {
        if (strpos($key, 'SMART_TEST_') === 0 || strpos($key, 'SMART_PERF_TESTING_') === 0)
        {
            $filteredMessages[$key] = $value;
        }
    }
}

// Передаем в BX.message() ПЕРЕД подключением script.js
if (!empty($filteredMessages))
{
    ?>
    <script>
        (function() {
            var messages = <?= Json::encode($filteredMessages) ?>;
            if (typeof BX !== 'undefined' && typeof BX.message === 'function')
            {
                BX.message(messages);
            }
            else if (typeof BX !== 'undefined' && typeof BX.ready === 'function')
            {
                BX.ready(function() {
                    BX.message(messages);
                });
            }
        })();
    </script>
    <?php
}

// Подключаем script.js ПОСЛЕ загрузки фраз
\Bitrix\Main\Page\Asset::getInstance()->addJs($this->GetFolder() . '/script.js');
?>
```

**В script.js**:
```javascript
// Вместо хардкода
const message = BX.message('SMART_TEST_COMPLETED') || 'Тест завершен!';
```

---

## Changelog

### 2025-01-XX - Начало рефакторинга

**Добавлено**:
- Создан план рефакторинга компонента testing.pass
- Описаны все задачи для устранения замечаний
- Добавлено предупреждение о необходимости ознакомления с документацией перед началом работы
- Добавлены ссылки на LOCALIZATION.md и DEVELOPMENT.md в начале документа
- Добавлен раздел "Перед началом работы" с ключевыми правилами из документации
- Добавлен раздел о правилах PSR-12 согласно `docs/DEVELOPMENT.md`
- Добавлен пример правильного форматирования кода по PSR-12

**Выполнено**:
- ✅ Оптимизация AccessChecker - добавлено static кэширование getExternalUserId() с методом resetExternalUserId()
- ✅ Оптимизация AJAX-ответов - убран statuses из saveAnswer(), добавлен current_question_id для обновления на фронтенде
- ✅ Рефакторинг обработки ошибок - создан метод executeAjaxAction() и применен ко всем 10 AJAX-действиям компонента
- ✅ Замена $_SESSION - код уже использует Application::getSession() (проверено через grep)
- ✅ Кэширование структуры теста - создан метод getTestStructure() с кэшированием на 1 месяц, добавлена инвалидация кэша в TestService::saveTest() и TestService::deleteTest()
- ✅ Оптимизация методов получения вопросов - getNextQuestion() и getNextAvailableQuestion() теперь используют кэшированную структуру теста вместо множественных запросов к БД
- ✅ Соответствие PSR-12 - исправлены все найденные места несоответствия (фигурные скобки для управляющих конструкций на новой строке)
- ✅ Удаление логирования - удалены все console.log и console.error из script.js

**Требует создания шаблонов**:
- ⏸️ Race Condition - блокировка на фронтенде (требует реализации в существующем script.js)
- ✅ Локализация JavaScript-строк - выполнено (см. changelog.md)

**Примечание**: Шаблоны компонента (`templates/.default/`) уже существуют. Локализация JavaScript выполнена - все фразы загружаются из lang-файла через `$this->IncludeLangFile('', false, true)` и передаются в `BX.message()` перед подключением `script.js`.

---

## Приоритеты выполнения

1. **Высокий приоритет (безопасность)**:
   - ✅ Проверка безопасности (уже реализовано)

2. **Высокий приоритет (критичные баги)**:
   - ⏸️ Race Condition (блокировка) - требует создания шаблонов
   - ✅ Оптимизация AJAX-ответов

3. **Средний приоритет (производительность)**:
   - ✅ Кэширование структуры теста
   - ✅ Оптимизация AccessChecker

4. **Низкий приоритет (чистота кода)**:
   - ✅ Соответствие стандарту PSR-12 (исправлены основные места)
   - ✅ Рефакторинг обработки ошибок
   - ✅ Замена $_SESSION
   - ✅ Локализация JavaScript (выполнено - все фразы загружаются из lang-файла)

---

## Заметки

### Перед началом работы

**Обязательно ознакомьтесь с документацией**:

1. **Локализация** ([LOCALIZATION.md](../../LOCALIZATION.md)):
   - Структура lang-файлов компонента
   - Правила именования фраз (префиксы, суффиксы)
   - Загрузка фраз для JavaScript через `BX.message()`
   - Использование `IncludeLangFile()` и порядок загрузки
   - Правила работы с шаблонами

2. **Правила разработки** ([DEVELOPMENT.md](../../../DEVELOPMENT.md)):
   - Стандарт PSR-12 для PHP
   - Стиль форматирования (фигурные скобки, именование, типизация)
   - Использование ORM вместо прямых SQL-запросов
   - Принципы SOLID и DRY
   - Работа с сессиями через `Application::getSession()`
   - Архитектурные принципы (Infrastructure → Public → Internal)

3. **Дополнительно**:
   - Найти и изучить файлы шаблонов (template.php, script.js)
   - Проверить документацию Bitrix по использованию `FOR UPDATE` в ORM
   - Убедиться, что изменения не сломают существующую логику работы компонента
   - После каждого изменения проводить тестирование функциональности

### Ключевые правила из документации

#### Локализация (LOCALIZATION.md):
- ❌ **Никакого хардкода текстов** — все пользовательские строки должны быть в lang-файлах
- ✅ Lang-файл для шаблона находится в `templates/.default/lang/ru/template.php`
- ✅ Фразы загружаются через `$this->IncludeLangFile('', false, true)` **ПЕРЕД** подключением script.js
- ✅ В JavaScript использовать `BX.message('MESSAGE_CODE')` с fallback
- ✅ Именование: `SMART_PERF_TESTING_<COMPONENT>_<CATEGORY>_<NAME>`

#### Разработка (DEVELOPMENT.md):
- ✅ Открывающая фигурная скобка `{` на новой строке для классов, методов и управляющих конструкций
- ✅ Строгое сравнение (`===`, `!==`)
- ✅ Строгая типизация аргументов и возвращаемых значений
- ✅ PHPDoc для всех публичных методов
- ✅ Использовать ORM (`*Table`) вместо прямых SQL-запросов
- ✅ Использовать `Application::getInstance()->getSession()` вместо `$_SESSION`

