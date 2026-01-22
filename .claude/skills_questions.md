# Skills: Создание вопросов для тестов SmartPerfTesting

## Структура БД

### Таблицы
```
smart_perf_testing_question:
  - ID, TEST_ID, TEXT, TYPE, IMAGE_ID, REFERENCE_ANSWER, VALIDATION_RULES, SORT, POINTS

smart_perf_testing_option:
  - ID, QUESTION_ID, TEXT, IS_CORRECT ('Y'/'N'), SORT
```

### Типы вопросов (TYPE)

| Тип | Описание | Варианты | REFERENCE_ANSWER |
|-----|----------|----------|------------------|
| **SINGLE** | Один правильный ответ | Да, IS_CORRECT='Y' у одного | Текст правильного |
| **MULTI** | Несколько правильных | Да, IS_CORRECT='Y' у нескольких | Номера: '2,4,5' |
| **FREE** | Открытый ответ | Нет | Эталонный ответ |

---

## Шаблон FREE-вопроса

```php
$qNText = <<<'EOT'
**N. Заголовок вопроса**

**Контекст/Дана таблица/Структура:**

```sql
CREATE TABLE example (
    ID INT NOT NULL,
    ...
);
```

**Запрос/Код:**

```sql
SELECT * FROM example WHERE ...
```

**Задание:**

Чёткая формулировка задания. Оцените... / Предложите... / Объясните...
EOT;

$qNRef = <<<'EOT'
Эталонный ответ.
- Может содержать списки
- Примеры кода
- Объяснения
EOT;

$qNRules = <<<'EOT'
Критерии оценки ответа:
- Что обязательно должно быть
- Что допустимо, но не обязательно
- Какие альтернативные формулировки засчитываются
EOT;

$DB->Query("
    INSERT INTO smart_perf_testing_question
    (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
    VALUES (
        {$testId},
        '" . $DB->ForSql($qNText) . "',
        'FREE',
        N00,  -- 100, 200, 300...
        '" . $DB->ForSql($qNRef) . "',
        '" . $DB->ForSql($qNRules) . "',
        1
    )
");
```

---

## Шаблон SINGLE-вопроса

```php
$DB->Query("
    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
    VALUES (
        {$testId},
        'Текст вопроса?',
        'SINGLE',
        N00,
        'Текст правильного ответа',
        1
    )
");

$questionId = $DB->LastID();

if ($questionId > 0) {
    $DB->Query("
        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
        VALUES
            ({$questionId}, 'Правильный ответ', 'Y', 100),
            ({$questionId}, 'Неправильный 1', 'N', 200),
            ({$questionId}, 'Неправильный 2', 'N', 300),
            ({$questionId}, 'Неправильный 3', 'N', 400)
    ");
}
```

---

## Шаблон MULTI-вопроса

```php
$qText = <<<'EOT'
**N. Заголовок вопроса (TYPE = MULTI)**

Контекст или описание...
EOT;

$DB->Query("
    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
    VALUES (
        {$testId},
        '" . $DB->ForSql($qText) . "',
        'MULTI',
        N00,
        '2,4,5',  -- номера правильных вариантов (по SORT: 100=1, 200=2, ...)
        1
    )
");

$questionId = $DB->LastID();

if ($questionId > 0) {
    $DB->Query("
        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
        VALUES
        ({$questionId}, 'Вариант 1 (неверный)', 'N', 100),
        ({$questionId}, 'Вариант 2 (верный)', 'Y', 200),
        ({$questionId}, 'Вариант 3 (неверный)', 'N', 300),
        ({$questionId}, 'Вариант 4 (верный)', 'Y', 400),
        ({$questionId}, 'Вариант 5 (верный)', 'Y', 500),
        ({$questionId}, 'Вариант 6 (неверный)', 'N', 600)
    ");
}
```

---

## Стилистические правила

1. **Нумерация** — `**N. Заголовок**` жирным
2. **Markdown** — полная поддержка, включая блоки кода
3. **Блоки кода** — тройные бэктики с указанием языка (sql, php, json, text)
4. **Структура FREE-вопроса:**
   - Контекст (таблица, код)
   - Пример запроса/ситуации
   - Чёткое задание
5. **VALIDATION_RULES** — критерии для AI-проверки:
   - Что обязательно
   - Что допустимо
   - Какие формулировки эквивалентны

---

## Примеры хороших VALIDATION_RULES

### Для вопроса с несколькими частями:
```
В ответе обязательно должно быть (порядок не важен):
- Определение покрывающего индекса
- Преимущество использования
- Пример запроса
- Пример ALTER TABLE
```

### Для вопроса "оцените оптимальность":
```
Ответ обязательно должен содержать:
- Указание на то, что OR лучше заменить на IN
- Пример исправленного запроса с использованием IN
```

### Для вопроса с анализом индексов:
```
Для правильного ответа структура ответа не важна.
Важно:
- правильно указать где индексы будут использоваться полностью, частично и вообще не использоваться
- Верно указать основной смысл причины
```

---

## Экранирование

Всегда использовать `$DB->ForSql()` для текстов:
```php
'" . $DB->ForSql($text) . "'
```

Для обратных слэшей в тексте (например, namespace):
```php
'Bitrix\\\\Main\\\\ORM'  // отобразится как Bitrix\Main\ORM
```
