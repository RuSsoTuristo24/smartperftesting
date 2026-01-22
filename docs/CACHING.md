# Кэширование в модуле smartperftesting

## Обзор

Модуль использует встроенное API кэширования Bitrix для оптимизации производительности при получении данных о тестах и вопросах.

## Стратегия кэширования

### 1. Кэш количества вопросов теста

**Где используется:** `TestListService::getTestQuestionsCountCached()`

**Ключ кэша:** `questions_test_{TEST_ID}`

**Директория кэша:** `/smartperftesting/questions/{XX}/questions_test_{TEST_ID}/`
- `{XX}` — два символа из MD5 хэша для распределения кэша по поддиректориям

**TTL (время жизни):** 7 дней (604800 секунд)

**Кэшируемые данные:**
```php
[
    'TOTAL_QUESTIONS' => int,      // Общее количество вопросов в тесте
    'QUESTIONS_TO_SHOW' => int,    // Количество вопросов для показа (с учетом QUESTIONS_LIMIT)
]
```

**Логика:**
1. При загрузке списка тестов для каждого теста вызывается `getTestQuestionsCountCached()`
2. Метод проверяет кэш
3. Если кэш не найден:
   - Получает `QUESTIONS_LIMIT` из БД (количество вопросов в настройке теста)
   - Подсчитывает общее количество вопросов через `QuestionTable::getList()` с `count_total`
   - Определяет `QUESTIONS_TO_SHOW`:
     - Если `QUESTIONS_LIMIT > 0` и `QUESTIONS_LIMIT < TOTAL_QUESTIONS`: используется `QUESTIONS_LIMIT`
     - Иначе: используется `TOTAL_QUESTIONS`
   - Сохраняет результат в кэш на 7 дней

## Инвалидация кэша

Кэш инвалидируется автоматически при следующих операциях:

### 1. Сохранение теста
**Метод:** `TestService::saveTest()`
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)`
- Срабатывает при изменении `QUESTIONS_LIMIT` или других параметров теста

### 2. Удаление теста
**Метод:** `TestService::deleteTest()`
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)`

### 3. Сохранение вопроса
**Метод:** `QuestionService::saveQuestion()`
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)` при создании нового вопроса
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)` при обновлении вопроса
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)` при изменении вариантов ответа

### 4. Удаление вопроса
**Метод:** `TestingEditService::deleteQuestion()`
- Получает `TEST_ID` из удаляемого вопроса
- Вызывает `TestListService::invalidateTestQuestionsCache($testId)`

## Использование в коде

### Получение данных с кэшем

```php
$testListService = new TestListService();
$result = $testListService->getTestList($externalUserId);

// В $result['data']['TESTS'] каждый тест содержит:
// - QUESTIONS_TO_SHOW: количество вопросов для отображения
// - TOTAL_QUESTIONS: общее количество вопросов в БД
```

### Инвалидация кэша

```php
// Инвалидировать кэш для конкретного теста
TestListService::invalidateTestQuestionsCache($testId);
```

## API Bitrix, используемый для кэширования

```php
use Bitrix\Main\Data\Cache;

$cache = Cache::createInstance();

// Инициализация кэша для чтения
if ($cache->initCache($ttl, $cacheKey, $cacheDir)) {
    $data = $cache->getVars();
}

// Начало записи в кэш
$cache->startDataCache($ttl, $cacheKey, $cacheDir);

// Завершение записи в кэш
$cache->endDataCache($data);

// Отмена записи в кэш
$cache->abortDataCache();

// Очистка кэша
$cache->clean($cacheKey, $cacheDir);
```

## Структура директории кэша

```
/smartperftesting/questions/
├── ab/
│   └── questions_test_1/
│       └── кэш данных о вопросах теста #1
├── cd/
│   └── questions_test_2/
│       └── кэш данных о вопросах теста #2
└── ...
```

## Производительность

- **Первый запрос:** выполняется полный запрос в БД (~50-100ms)
- **Последующие запросы (7 дней):** данные берутся из кэша (~1-5ms)
- **При каждом изменении теста/вопросов:** кэш инвалидируется автоматически

## Отладка

Для отладки кэширования можно:

1. **Проверить, есть ли кэш в БД:**
   ```sql
   SELECT * FROM b_cache 
   WHERE CACHE_KEY LIKE 'questions_test_%'
   ```

2. **Очистить кэш вручную:**
   ```php
   $cache = \Bitrix\Main\Data\Cache::createInstance();
   $cache->clean('questions_test_1', '/smartperftesting/questions/ab/questions_test_1/');
   ```

3. **Полностью очистить весь кэш модуля:**
   ```php
   \Bitrix\Main\Data\Cache::createInstance()->clean(null, '/smartperftesting/');
   ```

## Дальнейшие улучшения

Возможные улучшения кэширования:

1. Добавить кэширование статистики пользователя по тестам
2. Кэшировать результаты рейтингов в отчетах
3. Рассмотреть использование Redis вместо встроенного кэша Bitrix для больших нагрузок
