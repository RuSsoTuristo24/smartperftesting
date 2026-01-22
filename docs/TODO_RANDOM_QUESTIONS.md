# TODO: Реализация случайных вопросов и ограничения количества

## Общее описание задачи

Реализовать функционал, позволяющий:
1. Показывать ограниченное количество вопросов из общего пула (например, 10 из 50)
2. Выбирать вопросы случайным образом для каждого пользователя
3. Показывать вопросы в случайном порядке
4. Опционально перемешивать варианты ответов (для SINGLE/MULTI)
5. Сохранять конфигурацию при продолжении теста
6. **Указывать обязательные вопросы, которые всегда включаются в тест**

---

## Архитектурное решение

### Выбранный подход: Добавление поля SORT_ORDER в QuestionStatusTable + IS_REQUIRED в QuestionTable

**Почему этот подход:**
- Минимальные изменения в существующей логике
- Порядок вопросов уникален для каждой попытки (хранится в QuestionStatus)
- При продолжении теста (resumeTest) порядок автоматически сохраняется
- Не требует новых таблиц
- Интегрируется с существующим кэшированием
- Обязательные вопросы легко помечаются флагом в таблице вопросов

**Альтернативы, которые рассмотрены и отклонены:**
1. JSON поле в Attempt - сложнее работать с джойнами, избыточно
2. Отдельная таблица attempt_questions - дублирование QuestionStatus
3. Отдельная таблица required_questions - избыточно, достаточно флага

---

## Этапы реализации

### Этап 1: Миграция БД

#### 1.1 Изменения в таблице `smart_perf_testing_test`

Добавить новые поля настроек:

```sql
ALTER TABLE smart_perf_testing_test
ADD COLUMN QUESTIONS_LIMIT INT(11) NOT NULL DEFAULT 0,
ADD COLUMN RANDOMIZE_QUESTIONS CHAR(1) NOT NULL DEFAULT 'N',
ADD COLUMN RANDOMIZE_OPTIONS CHAR(1) NOT NULL DEFAULT 'N';
```

#### 1.2 Изменения в таблице `smart_perf_testing_question`

Добавить поле для обязательных вопросов:

```sql
ALTER TABLE smart_perf_testing_question
ADD COLUMN IS_REQUIRED CHAR(1) NOT NULL DEFAULT 'N';

CREATE INDEX IX_Q_TEST_REQUIRED ON smart_perf_testing_question (TEST_ID, IS_REQUIRED);
```

#### 1.3 Изменения в таблице `smart_perf_testing_question_status`

Добавить поле для индивидуального порядка:

```sql
ALTER TABLE smart_perf_testing_question_status
ADD COLUMN SORT_ORDER INT(11) NOT NULL DEFAULT 0;

CREATE INDEX IX_QS_ATTEMPT_SORT ON smart_perf_testing_question_status (ATTEMPT_ID, SORT_ORDER);
```

**Файл миграции:** `install/db/migrations/migration_X.php`

---

### Этап 2: Обновление ORM моделей

#### 2.1 TestTable.php

Добавить поля в `getMap()`:

```php
new IntegerField(
    'QUESTIONS_LIMIT',
    [
        'default_value' => 0,
        'title' => 'Количество вопросов для показа (0 = все)'
    ]
),
new BooleanField(
    'RANDOMIZE_QUESTIONS',
    [
        'values' => ['N', 'Y'],
        'default_value' => 'N',
        'title' => 'Случайный порядок вопросов'
    ]
),
new BooleanField(
    'RANDOMIZE_OPTIONS',
    [
        'values' => ['N', 'Y'],
        'default_value' => 'N',
        'title' => 'Случайный порядок вариантов ответа'
    ]
),
```

#### 2.2 QuestionTable.php

Добавить поле в `getMap()`:

```php
new BooleanField(
    'IS_REQUIRED',
    [
        'values' => ['N', 'Y'],
        'default_value' => 'N',
        'title' => 'Обязательный вопрос'
    ]
),
```

#### 2.3 QuestionStatusTable.php

Добавить поле в `getMap()`:

```php
new IntegerField(
    'SORT_ORDER',
    [
        'default_value' => 0,
        'title' => 'Порядок вопроса в попытке'
    ]
),
```

Изменить метод `getAllByAttempt()`:

```php
public static function getAllByAttempt($attemptId)
{
    return self::getList([
        'filter' => ['ATTEMPT_ID' => $attemptId],
        'select' => ['*', 'QUESTION_SORT' => 'QUESTION.SORT'],
        // ВАЖНО: Сортировка теперь по SORT_ORDER, а не по QUESTION.SORT
        'order' => ['SORT_ORDER' => 'ASC', 'QUESTION_ID' => 'ASC']
    ])->fetchAll();
}
```

---

### Этап 3: Изменения в TestingPassService.php

#### 3.1 Метод startTest() — КЛЮЧЕВЫЕ ИЗМЕНЕНИЯ

**Текущая логика (строки ~297-329):**
```php
// Создать записи в question_status для всех вопросов теста
$questions = QuestionTable::getList([
    'filter' => ['TEST_ID' => $testId],
    'order' => ['SORT' => 'ASC'],
    'select' => ['ID']
])->fetchAll();

$firstQuestionId = null;
foreach ($questions as $index => $question) {
    // Создаёт QuestionStatus для ВСЕХ вопросов
}
```

**Новая логика с обязательными вопросами:**

```php
// 1. Получить настройки теста
$test = TestTable::getList([
    'filter' => ['ID' => $testId],
    'select' => [
        'DURATION',
        'ALLOWED_INCORRECT_ATTEMPTS',
        // ... существующие поля ...
        'QUESTIONS_LIMIT',      // НОВОЕ
        'RANDOMIZE_QUESTIONS',  // НОВОЕ
        'RANDOMIZE_OPTIONS'     // НОВОЕ
    ]
])->fetch();

$questionsLimit = (int)($test['QUESTIONS_LIMIT'] ?? 0);
$randomizeQuestions = ($test['RANDOMIZE_QUESTIONS'] ?? 'N') === 'Y';
$randomizeOptions = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';

// 2. Получить все вопросы теста, РАЗДЕЛЯЯ обязательные и необязательные
$allQuestions = QuestionTable::getList([
    'filter' => ['TEST_ID' => $testId],
    'order' => ['SORT' => 'ASC'],
    'select' => ['ID', 'IS_REQUIRED']
])->fetchAll();

// Разделяем вопросы на обязательные и необязательные
$requiredQuestions = [];
$optionalQuestions = [];
foreach ($allQuestions as $question) {
    if ($question['IS_REQUIRED'] === 'Y') {
        $requiredQuestions[] = $question;
    } else {
        $optionalQuestions[] = $question;
    }
}

// 3. Формируем выборку вопросов для попытки
$selectedQuestions = [];

// 3a. Сначала добавляем ВСЕ обязательные вопросы
$selectedQuestions = $requiredQuestions;

// 3b. Затем добираем необязательные до лимита
if ($questionsLimit > 0) {
    $remainingSlots = $questionsLimit - count($requiredQuestions);

    if ($remainingSlots > 0 && !empty($optionalQuestions)) {
        // Случайная выборка из необязательных
        if ($remainingSlots >= count($optionalQuestions)) {
            // Нужно больше чем есть — берём все
            $selectedQuestions = array_merge($selectedQuestions, $optionalQuestions);
        } else {
            // Случайная выборка N вопросов из необязательных
            $randomKeys = array_rand($optionalQuestions, $remainingSlots);
            if (!is_array($randomKeys)) {
                $randomKeys = [$randomKeys];
            }
            foreach ($randomKeys as $key) {
                $selectedQuestions[] = $optionalQuestions[$key];
            }
        }
    }
    // Если обязательных больше чем лимит — показываем все обязательные (лимит превышен)
} else {
    // Лимит = 0 — показываем все вопросы
    $selectedQuestions = $allQuestions;
}

// 4. Определить порядок вопросов
if ($randomizeQuestions) {
    shuffle($selectedQuestions);
}

// 5. Создать QuestionStatus с SORT_ORDER
$firstQuestionId = null;
foreach ($selectedQuestions as $sortOrder => $question) {
    $questionStatusData = [
        'ATTEMPT_ID' => $attemptId,
        'QUESTION_ID' => $question['ID'],
        'STATUS' => $sortOrder === 0 ? 'IN_PROGRESS' : 'NOT_STARTED',
        'ATTEMPTS_COUNT' => 0,
        'SORT_ORDER' => $sortOrder + 1  // ВАЖНО: Индивидуальный порядок
    ];

    if ($sortOrder === 0) {
        $questionStatusData['DATE_START'] = new DateTime();
        $firstQuestionId = $question['ID'];
    }

    QuestionStatusTable::add($questionStatusData);
}
```

#### 3.2 Метод getNextAvailableQuestion()

**Текущая логика (строки ~1860-1910):**
- Использует `getTestStructure()` для получения всех вопросов
- Сортирует по `QUESTION.SORT` через кэш

**Новая логика:**

```php
private function getNextAvailableQuestion(int $attemptId, ?int $afterQuestionId = null): Result
{
    $result = new Result();

    $attempt = AttemptTable::getById($attemptId)->fetch();
    if (!$attempt) {
        return $result->addError(new Error('Attempt not found'));
    }

    $testId = $attempt['TEST_ID'];

    // Получить статусы с SORT_ORDER (уже отсортированы по SORT_ORDER)
    $allStatuses = QuestionStatusTable::getAllByAttempt($attemptId);

    // Найти текущий SORT_ORDER
    $currentSortOrder = 0;
    if ($afterQuestionId) {
        foreach ($allStatuses as $status) {
            if ((int)$status['QUESTION_ID'] === $afterQuestionId) {
                $currentSortOrder = (int)$status['SORT_ORDER'];
                break;
            }
        }
    }

    // Найти следующий доступный вопрос по SORT_ORDER
    $nextQuestionId = null;
    $fallbackQuestionId = null;

    foreach ($allStatuses as $status) {
        if (in_array($status['STATUS'], ['ANSWERED', 'FAILED'])) {
            continue; // Пропускаем недоступные
        }

        $statusSortOrder = (int)$status['SORT_ORDER'];

        // Ищем следующий после текущего
        if ($afterQuestionId && $statusSortOrder > $currentSortOrder && !$nextQuestionId) {
            $nextQuestionId = (int)$status['QUESTION_ID'];
            break;
        }

        // Запоминаем первый доступный как fallback
        if (!$fallbackQuestionId) {
            $fallbackQuestionId = (int)$status['QUESTION_ID'];
        }
    }

    $questionId = $nextQuestionId ?: $fallbackQuestionId;

    if (!$questionId) {
        return $result->setData(['question' => null]);
    }

    // Получить данные вопроса из кэша структуры теста
    $testStructure = $this->getTestStructure($testId);
    $question = null;
    foreach ($testStructure as $q) {
        if ((int)$q['ID'] === $questionId) {
            $question = $q;
            break;
        }
    }

    if ($question) {
        $question['TEXT_HTML'] = MarkdownFormatter::format($question['TEXT']);

        // НОВОЕ: Перемешать варианты ответов если включено
        if (isset($question['OPTIONS']) && $this->shouldRandomizeOptions($testId)) {
            shuffle($question['OPTIONS']);
        }
    }

    return $result->setData(['question' => $question]);
}

// Вспомогательный метод для проверки настройки
private function shouldRandomizeOptions(int $testId): bool
{
    static $cache = [];
    if (!isset($cache[$testId])) {
        $test = TestTable::getList([
            'filter' => ['ID' => $testId],
            'select' => ['RANDOMIZE_OPTIONS']
        ])->fetch();
        $cache[$testId] = ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y';
    }
    return $cache[$testId];
}
```

#### 3.3 Метод buildQuestionStatuses()

Проверить, что метод использует `SORT_ORDER` для порядка статусов в ответе фронтенду.

---

### Этап 4: Изменения в кэшировании

#### 4.1 Обновление getTestStructure()

Добавить `IS_REQUIRED` в выборку для отображения на фронтенде:

```php
$questions = QuestionTable::getList([
    'filter' => ['TEST_ID' => $testId],
    'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
    'select' => ['ID', 'TEXT', 'TYPE', 'IMAGE_ID', 'SORT', 'POINTS', 'IS_REQUIRED']  // Добавлено IS_REQUIRED
])->fetchAll();
```

#### 4.2 Инвалидация кэша

При изменении `IS_REQUIRED` вопроса — нужно сбросить кэш структуры теста:

```php
// После обновления вопроса
$cache = Cache::createInstance();
$cache->clean('test_structure_' . $testId, '/smartperftesting/test_structure/');
```

---

### Этап 5: Админка — список вопросов (question.list)

#### 5.1 Добавить отображение статуса "Обязательный"

**Файл:** `install/components/smartperftesting/question.list/templates/.default/template.php`

В блоке с лейблами (строки ~84-93) добавить:

```php
<div class="ui-tile-box-subtitle">
    <span class="ui-label ui-label-primary ui-label-fill ui-label-sm">
        <span class="ui-label-inner"><?= htmlspecialcharsbx($question['TYPE']) ?></span>
    </span>
    <?php if ($question['IMAGE_ID']): ?>
        <span class="ui-label ui-label-light ui-label-fill ui-label-sm">
            <span class="ui-label-inner">
                <?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_HAS_IMAGE') ?>
            </span>
        </span>
    <?php endif; ?>

    <!-- НОВОЕ: Лейбл "Обязательный" -->
    <?php if ($question['IS_REQUIRED'] === 'Y'): ?>
        <span class="ui-label ui-label-danger ui-label-fill ui-label-sm">
            <span class="ui-label-inner">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_IS_REQUIRED') ?>
            </span>
        </span>
    <?php endif; ?>
</div>
```

#### 5.2 Добавить кнопку переключения "Обязательный"

В блок управления (строки ~97-124) добавить кнопку:

```php
<div class="ui-btn-group">
    <!-- НОВОЕ: Кнопка переключения обязательности -->
    <button class="toggle-required ui-btn --air ui-btn-no-caps ui-btn-sm
            <?= $question['IS_REQUIRED'] === 'Y' ? '--style-filled-warning' : '--style-outline' ?>"
            data-id="<?= $question['ID'] ?>"
            data-required="<?= $question['IS_REQUIRED'] ?>"
            title="<?= $question['IS_REQUIRED'] === 'Y'
                ? Loc::getMessage('SMART_PERF_TESTING_QUESTION_MAKE_OPTIONAL')
                : Loc::getMessage('SMART_PERF_TESTING_QUESTION_MAKE_REQUIRED') ?>">
        <span class="ui-btn-text">
            <span class="ui-btn-text-inner">
                <?= $question['IS_REQUIRED'] === 'Y' ? '★' : '☆' ?>
            </span>
        </span>
    </button>

    <!-- Существующие кнопки сортировки -->
    <div class="ui-btn-group ui-btn-group-vertical">
        <!-- ... -->
    </div>
</div>
```

#### 5.3 JavaScript для переключения

**Файл:** `install/components/smartperftesting/question.list/templates/.default/script.js`

```javascript
// Обработчик переключения обязательности
document.querySelectorAll('.toggle-required').forEach(btn => {
    btn.addEventListener('click', function() {
        const questionId = this.dataset.id;
        const currentRequired = this.dataset.required;
        const newRequired = currentRequired === 'Y' ? 'N' : 'Y';

        BX.ajax.runAction('smartperftesting:question.toggleRequired', {
            data: {
                questionId: questionId,
                isRequired: newRequired
            }
        }).then(response => {
            if (response.status === 'success') {
                // Обновляем UI
                this.dataset.required = newRequired;
                this.classList.toggle('--style-filled-warning', newRequired === 'Y');
                this.classList.toggle('--style-outline', newRequired === 'N');
                this.querySelector('.ui-btn-text-inner').textContent = newRequired === 'Y' ? '★' : '☆';

                // Обновляем лейбл
                const tile = this.closest('.ui-tile-box');
                let label = tile.querySelector('.ui-label-danger');
                if (newRequired === 'Y' && !label) {
                    // Добавить лейбл
                    const subtitle = tile.querySelector('.ui-tile-box-subtitle');
                    subtitle.insertAdjacentHTML('beforeend',
                        '<span class="ui-label ui-label-danger ui-label-fill ui-label-sm">' +
                        '<span class="ui-label-inner">' + BX.message('SMART_PERF_TESTING_QUESTION_IS_REQUIRED') + '</span></span>'
                    );
                } else if (newRequired === 'N' && label) {
                    // Удалить лейбл
                    label.remove();
                }
            }
        });
    });
});
```

#### 5.4 AJAX-экшен в компоненте

**Файл:** `install/components/smartperftesting/question.list/class.php`

```php
public function toggleRequiredAction(int $questionId, string $isRequired): array
{
    if (!AccessChecker::isAdmin()) {
        throw new AccessDeniedException();
    }

    $result = QuestionTable::update($questionId, [
        'IS_REQUIRED' => $isRequired === 'Y' ? 'Y' : 'N'
    ]);

    if ($result->isSuccess()) {
        // Сбросить кэш структуры теста
        $question = QuestionTable::getById($questionId)->fetch();
        if ($question) {
            $cache = Cache::createInstance();
            $cache->clean('test_structure_' . $question['TEST_ID'], '/smartperftesting/test_structure/');
        }

        return ['success' => true];
    }

    return ['success' => false, 'errors' => $result->getErrorMessages()];
}
```

---

### Этап 6: Админка — форма редактирования вопроса (question.edit)

#### 6.1 Добавить чекбокс "Обязательный вопрос"

**Файл:** `install/components/smartperftesting/question.edit/templates/.default/template.php`

После блока выбора типа вопроса (строки ~68-92) добавить:

```php
<!-- Обязательный вопрос -->
<div class="card shadow-sm spt-card spt-mb-md">
    <div class="card-body">
        <div class="ui-ctl ui-ctl-checkbox">
            <label class="ui-ctl-label-ext">
                <input type="checkbox"
                       class="ui-ctl-element"
                       name="IS_REQUIRED"
                       value="Y"
                       <?= ($question['IS_REQUIRED'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                <div class="ui-ctl-label-text">
                    <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_IS_REQUIRED') ?>
                </div>
            </label>
            <small class="ui-ctl-label-text text-muted">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_IS_REQUIRED_HINT') ?>
            </small>
        </div>
    </div>
</div>
```

#### 6.2 Обработка сохранения

**Файл:** `install/components/smartperftesting/question.edit/class.php`

В методе сохранения добавить обработку поля:

```php
$questionData = [
    'TEXT' => $request->getPost('TEXT'),
    'TYPE' => $request->getPost('TYPE'),
    // ... существующие поля ...
    'IS_REQUIRED' => $request->getPost('IS_REQUIRED') === 'Y' ? 'Y' : 'N',  // НОВОЕ
];
```

---

### Этап 7: Админка — форма редактирования теста (test.edit)

#### 7.1 Добавить секцию "Случайные вопросы"

**Файл:** `install/components/smartperftesting/test.edit/templates/.default/template.php`

```html
<!-- Секция: Случайные вопросы -->
<div class="card shadow-sm spt-card spt-mb-md">
    <div class="card-body">
        <h5 class="card-title mb-3">
            <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_SECTION_RANDOM') ?>
        </h5>

        <!-- Количество вопросов -->
        <div class="ui-ctl ui-ctl-textbox ui-ctl-block mb-3">
            <label class="ui-ctl-label-text">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT') ?>
            </label>
            <input type="number"
                   class="ui-ctl-element"
                   name="QUESTIONS_LIMIT"
                   min="0"
                   value="<?= (int)($arResult['TEST']['QUESTIONS_LIMIT'] ?? 0) ?>">
            <small class="ui-ctl-label-text text-muted">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT_HINT') ?>
            </small>
        </div>

        <!-- Случайный порядок вопросов -->
        <div class="ui-ctl ui-ctl-checkbox mb-3">
            <label class="ui-ctl-label-ext">
                <input type="checkbox"
                       class="ui-ctl-element"
                       name="RANDOMIZE_QUESTIONS"
                       value="Y"
                       <?= ($arResult['TEST']['RANDOMIZE_QUESTIONS'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                <div class="ui-ctl-label-text">
                    <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS') ?>
                </div>
            </label>
        </div>

        <!-- Случайный порядок вариантов -->
        <div class="ui-ctl ui-ctl-checkbox">
            <label class="ui-ctl-label-ext">
                <input type="checkbox"
                       class="ui-ctl-element"
                       name="RANDOMIZE_OPTIONS"
                       value="Y"
                       <?= ($arResult['TEST']['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                <div class="ui-ctl-label-text">
                    <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS') ?>
                </div>
            </label>
        </div>

        <!-- Информация об обязательных вопросах -->
        <?php if (!empty($arResult['REQUIRED_QUESTIONS_COUNT'])): ?>
        <div class="ui-alert ui-alert-warning ui-alert-icon-warning mt-3">
            <span class="ui-alert-message">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_REQUIRED_QUESTIONS_INFO', [
                    '#COUNT#' => $arResult['REQUIRED_QUESTIONS_COUNT']
                ]) ?>
            </span>
        </div>
        <?php endif; ?>
    </div>
</div>
```

#### 7.2 Валидация в class.php

```php
// Получить количество обязательных вопросов
$requiredCount = QuestionTable::getCount([
    'TEST_ID' => $testId,
    'IS_REQUIRED' => 'Y'
]);

// Предупреждение если лимит меньше количества обязательных
$questionsLimit = (int)$request->getPost('QUESTIONS_LIMIT');
if ($questionsLimit > 0 && $questionsLimit < $requiredCount) {
    // Предупреждение: лимит будет превышен из-за обязательных вопросов
    $this->arResult['WARNINGS'][] = Loc::getMessage(
        'SMART_PERF_TESTING_TEST_EDIT_LIMIT_LESS_THAN_REQUIRED',
        ['#LIMIT#' => $questionsLimit, '#REQUIRED#' => $requiredCount]
    );
}
```

---

### Этап 8: Обработка продолжения теста (resumeTest)

**Текущая логика работает БЕЗ изменений!**

При `resumeTest()`:
1. Берётся существующая попытка с `STATUS = 'IN_PROGRESS'`
2. `QuestionStatus` уже содержит выбранные вопросы с `SORT_ORDER`
3. `CURRENT_QUESTION_ID` указывает на текущий вопрос
4. `getNextAvailableQuestion()` использует `SORT_ORDER` из `QuestionStatus`

**Вывод:** Функционал продолжения теста работает автоматически благодаря хранению `SORT_ORDER` в `QuestionStatus`.

---

### Этап 9: Языковые файлы

#### 9.1 Русский язык

**Файл:** `lang/ru/lib/Internal/Model/QuestionTable.php`
```php
$MESS['SMART_PERF_TESTING_QUESTION_IS_REQUIRED'] = 'Обязательный';
```

**Файл:** `lang/ru/install/components/smartperftesting/question.list/templates/.default/template.php`
```php
$MESS['SMART_PERF_TESTING_QUESTION_IS_REQUIRED'] = 'Обязательный';
$MESS['SMART_PERF_TESTING_QUESTION_MAKE_REQUIRED'] = 'Сделать обязательным';
$MESS['SMART_PERF_TESTING_QUESTION_MAKE_OPTIONAL'] = 'Сделать необязательным';
```

**Файл:** `lang/ru/install/components/smartperftesting/question.edit/templates/.default/template.php`
```php
$MESS['SMART_PERF_TESTING_QUESTION_EDIT_FIELD_IS_REQUIRED'] = 'Обязательный вопрос';
$MESS['SMART_PERF_TESTING_QUESTION_EDIT_FIELD_IS_REQUIRED_HINT'] = 'Этот вопрос всегда будет включён в тест, независимо от случайной выборки';
```

**Файл:** `lang/ru/install/components/smartperftesting/test.edit/templates/.default/template.php`
```php
$MESS['SMART_PERF_TESTING_TEST_EDIT_SECTION_RANDOM'] = 'Случайные вопросы';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT'] = 'Количество вопросов для показа';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT_HINT'] = '0 = показывать все вопросы';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS'] = 'Случайный порядок вопросов';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS'] = 'Случайный порядок вариантов ответа';
$MESS['SMART_PERF_TESTING_TEST_EDIT_REQUIRED_QUESTIONS_INFO'] = 'В тесте #COUNT# обязательных вопросов. Они всегда будут включены в тест.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_LIMIT_LESS_THAN_REQUIRED'] = 'Внимание: лимит (#LIMIT#) меньше количества обязательных вопросов (#REQUIRED#). Будут показаны все обязательные вопросы.';
```

---

### Этап 10: Тестирование

#### 10.1 Сценарии тестирования

1. **Базовый случай без рандомизации:**
   - QUESTIONS_LIMIT = 0, RANDOMIZE = N, нет обязательных
   - Ожидание: все вопросы в исходном порядке (по SORT)

2. **Только обязательные вопросы:**
   - Пометить 3 вопроса как обязательные
   - QUESTIONS_LIMIT = 0
   - Ожидание: все вопросы показываются, обязательные помечены в UI

3. **Лимит с обязательными:**
   - 20 вопросов, 5 обязательных
   - QUESTIONS_LIMIT = 10
   - Ожидание: 5 обязательных + 5 случайных из остальных 15

4. **Лимит меньше обязательных:**
   - 20 вопросов, 8 обязательных
   - QUESTIONS_LIMIT = 5
   - Ожидание: показываются все 8 обязательных (предупреждение в админке)

5. **Случайный порядок с обязательными:**
   - RANDOMIZE_QUESTIONS = Y
   - 3 обязательных вопроса
   - Ожидание: обязательные вопросы перемешаны вместе с остальными

6. **Продолжение теста:**
   - Начать тест с рандомизацией, ответить на 3 вопроса, закрыть
   - Продолжить тест
   - Ожидание: те же вопросы в том же порядке

7. **Переключение обязательности в UI:**
   - Кликнуть на звёздочку в списке вопросов
   - Ожидание: статус меняется, лейбл появляется/исчезает

8. **Редактирование вопроса:**
   - Открыть вопрос, установить чекбокс "Обязательный"
   - Ожидание: сохраняется, отображается в списке

---

## Нюансы и подводные камни

### 1. Расчёт MAX_SCORE

**Проблема:** Если показываем 10 вопросов из 50, `MAX_SCORE` должен считаться по 10 вопросам.

**Решение:** В `calculateAndFinalizeAttempt()`:
```php
// Получить только выбранные вопросы для этой попытки
$attemptQuestionIds = [];
$statuses = QuestionStatusTable::getAllByAttempt($attemptId);
foreach ($statuses as $status) {
    $attemptQuestionIds[] = $status['QUESTION_ID'];
}

// MAX_SCORE = сумма POINTS только выбранных вопросов
$questions = QuestionTable::getList([
    'filter' => ['@ID' => $attemptQuestionIds],
    'select' => ['POINTS']
])->fetchAll();

$maxScore = 0;
foreach ($questions as $q) {
    $maxScore += (int)($q['POINTS'] ?? 1);
}
```

### 2. Алгоритм выборки вопросов

**Порядок:**
1. Взять ВСЕ обязательные вопросы (IS_REQUIRED = 'Y')
2. Если `QUESTIONS_LIMIT = 0` — добавить все необязательные
3. Если `QUESTIONS_LIMIT > 0`:
   - Вычислить `remainingSlots = QUESTIONS_LIMIT - count(обязательных)`
   - Если `remainingSlots > 0` — добрать случайные из необязательных
   - Если `remainingSlots <= 0` — показать только обязательные
4. Если `RANDOMIZE_QUESTIONS = Y` — перемешать итоговый массив

### 3. Статистика по обязательным вопросам

В отчётах можно показывать:
- Сколько раз вопрос был показан (для необязательных — меньше 100%)
- Процент правильных ответов
- Пометку "обязательный" рядом с вопросом

### 4. Миграция существующих записей

```sql
-- Все существующие вопросы станут необязательными (по умолчанию)
-- Это корректное поведение

-- Заполнить SORT_ORDER для существующих записей
UPDATE smart_perf_testing_question_status qs
JOIN smart_perf_testing_question q ON qs.QUESTION_ID = q.ID
SET qs.SORT_ORDER = q.SORT
WHERE qs.SORT_ORDER = 0;
```

### 5. Граничные случаи

| Случай | Поведение |
|--------|-----------|
| Все вопросы обязательные | Показываются все, лимит игнорируется |
| Нет обязательных, LIMIT = 0 | Все вопросы |
| Нет обязательных, LIMIT = 5 | 5 случайных |
| 3 обязательных, LIMIT = 10, всего 8 | 3 обязательных + 5 необязательных = 8 |
| 10 обязательных, LIMIT = 5 | 10 обязательных (предупреждение) |
| LIMIT > total questions | Все вопросы |

---

## Порядок выполнения

### Выполнено (2026-01-20)

1. [x] Создать миграцию БД (этап 1) — добавлено в install.sql
2. [x] Обновить QuestionTable.php — добавить IS_REQUIRED (этап 2.2)
3. [x] Обновить TestTable.php (этап 2.1) — QUESTIONS_LIMIT, RANDOMIZE_QUESTIONS, RANDOMIZE_OPTIONS
4. [x] Обновить QuestionStatusTable.php (этап 2.3) — SORT_ORDER + getAllByAttempt()
5. [x] Изменить startTest() в TestingPassService.php (этап 3.1) — логика выбора и рандомизации
6. [x] Изменить getNextAvailableQuestion() (этап 3.2) — использует SORT_ORDER + рандомизация опций
7. [x] Обновить getTestStructure() для кэширования IS_REQUIRED (этап 4.1)
8. [x] Проверить calculateAndFinalizeAttempt() для MAX_SCORE (нюанс 1) — считает по вопросам попытки
9. [x] Добавить UI в question.list — лейбл и кнопка (этап 5)
10. [x] Добавить AJAX-экшен toggleRequired (этап 5.4) — в компоненте + TestingEditService
11. [x] Добавить чекбокс в question.edit (этап 6) — template + QuestionService
12. [x] Добавить секцию в test.edit (этап 7) — template + TestService
13. [x] Добавить языковые файлы (этап 9) — question.list, question.edit, test.edit

### Осталось проверить/сделать

14. [ ] **Протестировать все сценарии (этап 10)** — ручное тестирование после переустановки модуля
    - [ ] Базовый случай без рандомизации
    - [ ] Только обязательные вопросы
    - [ ] Лимит с обязательными
    - [ ] Лимит меньше обязательных
    - [ ] Случайный порядок с обязательными
    - [ ] Продолжение теста (resumeTest)
    - [ ] Переключение обязательности в UI
    - [ ] Редактирование вопроса с чекбоксом
    - [ ] Сохранение настроек теста

15. [ ] **Опционально:** Добавить предупреждение в test.edit, если QUESTIONS_LIMIT < count(обязательных)

---

## Связанные файлы для изменения

```
lib/Internal/Model/TestTable.php
lib/Internal/Model/QuestionTable.php
lib/Internal/Model/QuestionStatusTable.php
lib/Internal/Service/TestingPassService.php

install/db/migrations/migration_X.php (новый файл)

install/components/smartperftesting/question.list/class.php
install/components/smartperftesting/question.list/templates/.default/template.php
install/components/smartperftesting/question.list/templates/.default/script.js

install/components/smartperftesting/question.edit/class.php
install/components/smartperftesting/question.edit/templates/.default/template.php

install/components/smartperftesting/test.edit/class.php
install/components/smartperftesting/test.edit/templates/.default/template.php

lang/ru/... (языковые файлы)
```

---

## Визуализация UI

### Список вопросов (question.list)

```
┌─────────────────────────────────────────────────────────────────┐
│  1  │ Какой запрос использует индекс?                          │
│     │ [SINGLE] [Изображение] [★ Обязательный]     [☆] [↑] [↓] [✎] [✕] │
├─────────────────────────────────────────────────────────────────┤
│  2  │ Напишите оптимальный JOIN                                │
│     │ [FREE]                                       [☆] [↑] [↓] [✎] [✕] │
├─────────────────────────────────────────────────────────────────┤
│  3  │ Выберите правильные утверждения                          │
│     │ [MULTI] [★ Обязательный]                    [★] [↑] [↓] [✎] [✕] │
└─────────────────────────────────────────────────────────────────┘
```

### Карточка вопроса (question.edit)

```
┌─────────────────────────────────────────┐
│ Тип вопроса                             │
│ [▼ Один правильный ответ (SINGLE)    ]  │
└─────────────────────────────────────────┘

┌─────────────────────────────────────────┐
│ [✓] Обязательный вопрос                 │
│     Этот вопрос всегда будет включён    │
│     в тест, независимо от случайной     │
│     выборки                             │
└─────────────────────────────────────────┘
```

### Настройки теста (test.edit)

```
┌─────────────────────────────────────────┐
│ Случайные вопросы                       │
├─────────────────────────────────────────┤
│ Количество вопросов для показа          │
│ [ 10                               ]    │
│ 0 = показывать все вопросы              │
│                                         │
│ [✓] Случайный порядок вопросов          │
│ [ ] Случайный порядок вариантов ответа  │
│                                         │
│ ⚠️ В тесте 5 обязательных вопросов.     │
│    Они всегда будут включены в тест.    │
└─────────────────────────────────────────┘
```

---

## Дополнительные идеи на будущее

1. **Группы вопросов:** Выбирать N вопросов из каждой категории/группы
2. **Адаптивное тестирование:** Сложность следующего вопроса зависит от ответа
3. **Банк вопросов:** Несколько тестов могут использовать общий пул
4. **Веса вопросов:** Вероятность выбора зависит от веса (чаще показывать сложные)
5. **Взаимоисключающие вопросы:** Если показан вопрос A, не показывать B
