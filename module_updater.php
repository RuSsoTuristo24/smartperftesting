<?php

global $DB;

if (!function_exists('initSmartPerfTestingUpdater'))
{
    function initSmartPerfTestingUpdater($copyFiles = false)
    {
        include_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/classes/general/update_class.php');
        $updater = new CUpdater();
        $updater->Init(
            $curPath = '',
            'mysql',
            $updaterName = '',
            $curDir = '/local/modules/smartperftesting',
            'smartperftesting',
            $copyFiles ? 'ALL' : 'DB'
        );

        return $updater;
    }
}

if (!function_exists('getSmartPerfTestingUpdaterVersion'))
{
    function getSmartPerfTestingUpdaterVersion()
    {
        return (int) (COption::GetOptionInt('smartperftesting', '~database_schema_version', 0));
    }
}

if (!function_exists('setSmartPerfTestingUpdaterVersion'))
{
    function setSmartPerfTestingUpdaterVersion($version)
    {
        COption::SetOptionString('smartperftesting', '~database_schema_version', (int) $version);
    }
}

$currentVersion = getSmartPerfTestingUpdaterVersion();
$updater = initSmartPerfTestingUpdater(true);

if ($currentVersion < 1)
{
    // Создание демо-данных при первой установке
    if (
        $updater->canUpdateDatabase()
        && $updater->TableExists('smart_perf_testing_test')
    )
    {
        // Проверяем, есть ли уже тесты (чтобы не дублировать при переустановке)
        $existingTest = $DB->Query("SELECT ID FROM smart_perf_testing_test WHERE NAME = 'Основы Bitrix Framework' LIMIT 1");
        
        if (!$existingTest->Fetch())
        {
            // Создаем тестовый тест
            $DB->Query("
                INSERT INTO smart_perf_testing_test 
                (NAME, DESCRIPTION, ACTIVE, DATE_CREATE, PASSING_SCORE, DURATION, ALLOWED_INCORRECT_ATTEMPTS,
                 UNLIMITED_FREE_ATTEMPTS, ALLOW_OVERDUE_WITH_PENALTY, SHOW_AI_COMMENTS, SHOW_AI_COMMENTS_IN_RESULTS,
                 SHOW_USER_ANSWERS, SAVE_ADMIN_AI_COMMENT, MAX_ATTEMPTS, RESET_ATTEMPTS_PERIOD)
                VALUES (
                    'Основы Bitrix Framework',
                    'Тестирование знаний базовых концепций Bitrix D7',
                    'Y',
                    NOW(),
                    70,
                    3,
                    3,
                    'N',
                    'N',
                    'Y',
                    'Y',
                    'Y',
                    'N',
                    0,
                    0
                )
            ");
            
            $testId = $DB->LastID();
            
            if ($testId > 0)
            {
                // Вопрос 1: Single choice
                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        'Какой namespace используется для работы с ORM в Bitrix D7?',
                        'SINGLE',
                        100,
                        'Bitrix\\\\Main\\\\ORM',
                        1
                    )
                ");
                
                $question1Id = $DB->LastID();
                
                if ($question1Id > 0)
                {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES 
                            ({$question1Id}, 'Bitrix\\\\Main\\\\ORM', 'Y', 100),
                            ({$question1Id}, 'Bitrix\\\\Main\\\\Entity', 'N', 200),
                            ({$question1Id}, 'Bitrix\\\\Iblock\\\\ORM', 'N', 300),
                            ({$question1Id}, 'Bitrix\\\\D7\\\\ORM', 'N', 400)
                    ");
                }
                
                // Вопрос 2: Free text
                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        'Объясните, что такое DataManager в Bitrix D7 и для чего он используется.',
                        'FREE',
                        200,
                        'DataManager - это базовый класс для работы с таблицами БД через ORM. Он предоставляет методы для CRUD операций (add, update, delete, getList) и позволяет описывать структуру таблицы через метод getMap().',
                        1
                    )
                ");
                
                // Вопрос 3: Single choice (технический)
                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        'Какой метод используется для подключения модуля в Bitrix?',
                        'SINGLE',
                        300,
                        'Loader::includeModule()',
                        1
                    )
                ");
                
                $question3Id = $DB->LastID();
                
                if ($question3Id > 0)
                {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES 
                            ({$question3Id}, 'Loader::includeModule()', 'Y', 100),
                            ({$question3Id}, 'CModule::IncludeModule()', 'N', 200),
                            ({$question3Id}, 'require_once()', 'N', 300),
                            ({$question3Id}, 'include_module()', 'N', 400)
                    ");
                }
                
                // Вопрос 4: Multi choice
                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        'Какие из перечисленных функций Bitrix D7 предназначены для работы с сущностями ORM?',
                        'MULTI',
                        400,
                        'DataManager::add(), DataManager::update(), DataManager::delete(), DataManager::getList()',
                        1
                    )
                ");
                
                $question4Id = $DB->LastID();
                
                if ($question4Id > 0)
                {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES 
                            ({$question4Id}, 'DataManager::add()', 'Y', 100),
                            ({$question4Id}, 'DataManager::update()', 'Y', 200),
                            ({$question4Id}, 'CIBlockElement::Add()', 'N', 300),
                            ({$question4Id}, 'DataManager::delete()', 'Y', 400),
                            ({$question4Id}, 'CUser::Add()', 'N', 500),
                            ({$question4Id}, 'DataManager::getList()', 'Y', 600)
                    ");
                }
            }
        }
    }
    
    setSmartPerfTestingUpdaterVersion(1);
}

// Миграция 2: Добавление тестовых данных для отчетов
// DEMO-пользователи с уникальными идентификаторами, чтобы не пересекаться с реальными
if ($currentVersion < 2)
{
    if ($updater->canUpdateDatabase())
    {
        // Уникальные EXTERNAL_ID в диапазоне 999900001-999900005 (маловероятно пересечение с реальными)
        $demoExternalIds = [999900001, 999900002, 999900003, 999900004, 999900005];

        // Проверяем, есть ли уже демо-пользователи
        $existingUsers = $DB->Query("SELECT COUNT(*) as cnt FROM smart_perf_testing_external_user WHERE EXTERNAL_ID IN (" . implode(',', $demoExternalIds) . ")")->Fetch();

        if ($existingUsers['cnt'] == 0)
        {
            // Создаем демо-пользователей с явными маркерами [DEMO]
            $testUsers = [
                [
                    'EXTERNAL_ID' => 999900001,
                    'NAME' => '[DEMO] Алексей',
                    'LAST_NAME' => 'Тестов',
                    'EMAIL' => 'demo_user_1@test.smartperf.local',
                    'WORK_POSITION' => 'Senior Developer',
                    'WORK_DEPARTMENT' => '[DEMO] Разработка'
                ],
                [
                    'EXTERNAL_ID' => 999900002,
                    'NAME' => '[DEMO] Мария',
                    'LAST_NAME' => 'Демова',
                    'EMAIL' => 'demo_user_2@test.smartperf.local',
                    'WORK_POSITION' => 'QA Engineer',
                    'WORK_DEPARTMENT' => '[DEMO] Тестирование'
                ],
                [
                    'EXTERNAL_ID' => 999900003,
                    'NAME' => '[DEMO] Сергей',
                    'LAST_NAME' => 'Примеров',
                    'EMAIL' => 'demo_user_3@test.smartperf.local',
                    'WORK_POSITION' => 'Junior Developer',
                    'WORK_DEPARTMENT' => '[DEMO] Разработка'
                ],
                [
                    'EXTERNAL_ID' => 999900004,
                    'NAME' => '[DEMO] Елена',
                    'LAST_NAME' => 'Образцова',
                    'EMAIL' => 'demo_user_4@test.smartperf.local',
                    'WORK_POSITION' => 'Team Lead',
                    'WORK_DEPARTMENT' => '[DEMO] Управление'
                ],
                [
                    'EXTERNAL_ID' => 999900005,
                    'NAME' => '[DEMO] Дмитрий',
                    'LAST_NAME' => 'Пробный',
                    'EMAIL' => 'demo_user_5@test.smartperf.local',
                    'WORK_POSITION' => 'Middle Developer',
                    'WORK_DEPARTMENT' => '[DEMO] Разработка'
                ],
            ];

            foreach ($testUsers as $user)
            {
                $DB->Query("
                    INSERT INTO smart_perf_testing_external_user
                    (EXTERNAL_ID, NAME, LAST_NAME, EMAIL, WORK_POSITION, WORK_DEPARTMENT, DATE_CREATE)
                    VALUES
                    ({$user['EXTERNAL_ID']}, '{$user['NAME']}', '{$user['LAST_NAME']}', '{$user['EMAIL']}', '{$user['WORK_POSITION']}', '{$user['WORK_DEPARTMENT']}', NOW())
                ");
            }

            // Получаем ID теста "Основы Bitrix Framework"
            $testResult = $DB->Query("SELECT ID FROM smart_perf_testing_test WHERE NAME = 'Основы Bitrix Framework' LIMIT 1")->Fetch();
            if ($testResult)
            {
                $testId = $testResult['ID'];

                // Получаем все вопросы теста
                $questionsData = [];
                $questionsQuery = $DB->Query("SELECT ID, TYPE FROM smart_perf_testing_question WHERE TEST_ID = {$testId} ORDER BY SORT");
                while ($q = $questionsQuery->Fetch())
                {
                    $questionsData[] = $q;
                }
                $maxScore = count($questionsData);

                // Получаем опции для вопросов с выбором
                $optionsData = [];
                foreach ($questionsData as $q)
                {
                    if ($q['TYPE'] === 'SINGLE' || $q['TYPE'] === 'MULTI')
                    {
                        $optQuery = $DB->Query("SELECT ID, IS_CORRECT FROM smart_perf_testing_option WHERE QUESTION_ID = {$q['ID']} ORDER BY SORT");
                        $optionsData[$q['ID']] = [];
                        while ($opt = $optQuery->Fetch())
                        {
                            $optionsData[$q['ID']][] = $opt;
                        }
                    }
                }

                // Сценарии прохождения для демо-пользователей
                $testScenarios = [
                    // Пользователь 1: Отличник - всё правильно (100%)
                    [
                        'EXTERNAL_ID' => 999900001,
                        'SCORE' => $maxScore,
                        'STATUS' => 'COMPLETED',
                        'DATE_START' => date('Y-m-d H:i:s', strtotime('-5 days')),
                        'DATE_FINISH' => date('Y-m-d H:i:s', strtotime('-5 days +12 minutes')),
                        'ANSWERS_CORRECT' => [0, 1, 2, 3], // индексы вопросов с правильными ответами
                    ],
                    // Пользователь 2: Хорошист - 75%
                    [
                        'EXTERNAL_ID' => 999900002,
                        'SCORE' => max(1, (int)($maxScore * 0.75)),
                        'STATUS' => 'COMPLETED',
                        'DATE_START' => date('Y-m-d H:i:s', strtotime('-4 days')),
                        'DATE_FINISH' => date('Y-m-d H:i:s', strtotime('-4 days +18 minutes')),
                        'ANSWERS_CORRECT' => [0, 1, 2], // первые 3 правильно
                    ],
                    // Пользователь 3: Не сдал - 25%
                    [
                        'EXTERNAL_ID' => 999900003,
                        'SCORE' => max(1, (int)($maxScore * 0.25)),
                        'STATUS' => 'FAILED',
                        'DATE_START' => date('Y-m-d H:i:s', strtotime('-3 days')),
                        'DATE_FINISH' => date('Y-m-d H:i:s', strtotime('-3 days +25 minutes')),
                        'ANSWERS_CORRECT' => [0], // только первый правильно
                    ],
                    // Пользователь 4: На грани - 50%
                    [
                        'EXTERNAL_ID' => 999900004,
                        'SCORE' => max(1, (int)($maxScore * 0.5)),
                        'STATUS' => 'FAILED',
                        'DATE_START' => date('Y-m-d H:i:s', strtotime('-2 days')),
                        'DATE_FINISH' => date('Y-m-d H:i:s', strtotime('-2 days +15 minutes')),
                        'ANSWERS_CORRECT' => [0, 2], // 1-й и 3-й правильно
                    ],
                    // Пользователь 5: В процессе прохождения
                    [
                        'EXTERNAL_ID' => 999900005,
                        'SCORE' => 0,
                        'STATUS' => 'IN_PROGRESS',
                        'DATE_START' => date('Y-m-d H:i:s', strtotime('-30 minutes')),
                        'DATE_FINISH' => null,
                        'ANSWERS_CORRECT' => [], // ещё не отвечал
                    ],
                ];

                foreach ($testScenarios as $scenario)
                {
                    // Получаем ID внешнего пользователя
                    $userResult = $DB->Query("SELECT ID FROM smart_perf_testing_external_user WHERE EXTERNAL_ID = {$scenario['EXTERNAL_ID']}")->Fetch();
                    if (!$userResult) continue;

                    $externalUserId = $userResult['ID'];
                    $dateFinish = $scenario['DATE_FINISH'] ? "'{$scenario['DATE_FINISH']}'" : 'NULL';
                    $currentQuestionId = 'NULL';

                    // Для пользователя в процессе - указываем текущий вопрос
                    if ($scenario['STATUS'] === 'IN_PROGRESS' && count($questionsData) > 0)
                    {
                        $currentQuestionId = $questionsData[0]['ID'];
                    }

                    // Создаём попытку
                    $DB->Query("
                        INSERT INTO smart_perf_testing_attempt
                        (TEST_ID, USER_ID, EXTERNAL_USER_ID, DATE_START, DATE_FINISH, STATUS, SCORE, MAX_SCORE, CURRENT_QUESTION_ID)
                        VALUES
                        ({$testId}, 1, {$externalUserId}, '{$scenario['DATE_START']}', {$dateFinish}, '{$scenario['STATUS']}', {$scenario['SCORE']}, {$maxScore}, {$currentQuestionId})
                    ");

                    $attemptId = $DB->LastID();
                    if (!$attemptId) continue;

                    // Создаём ответы и статусы вопросов для завершённых попыток
                    if ($scenario['STATUS'] !== 'IN_PROGRESS')
                    {
                        foreach ($questionsData as $qIndex => $question)
                        {
                            $questionId = $question['ID'];
                            $isCorrectAnswer = in_array($qIndex, $scenario['ANSWERS_CORRECT']);
                            $isCorrectFlag = $isCorrectAnswer ? 'Y' : 'N';

                            // Статус вопроса
                            $qDateStart = date('Y-m-d H:i:s', strtotime($scenario['DATE_START']) + ($qIndex * 180)); // +3 мин на вопрос
                            $qDateAnswer = date('Y-m-d H:i:s', strtotime($qDateStart) + 120); // ответ через 2 мин

                            $DB->Query("
                                INSERT INTO smart_perf_testing_question_status
                                (ATTEMPT_ID, QUESTION_ID, STATUS, ATTEMPTS_COUNT, DATE_START, DATE_ANSWER)
                                VALUES
                                ({$attemptId}, {$questionId}, 'ANSWERED', 1, '{$qDateStart}', '{$qDateAnswer}')
                            ");

                            // Ответ пользователя
                            if ($question['TYPE'] === 'FREE')
                            {
                                // Для FREE-вопросов генерируем текстовый ответ
                                $userText = $isCorrectAnswer
                                    ? 'DataManager - это базовый класс для работы с таблицами БД через ORM в Bitrix D7. Предоставляет методы add, update, delete, getList.'
                                    : 'Это какой-то класс для работы с базой данных.';
                                $aiComment = $isCorrectAnswer
                                    ? 'Ответ верный. Вы правильно описали назначение DataManager.'
                                    : 'Ответ неполный. Не раскрыты ключевые методы и принципы работы.';

                                $DB->Query("
                                    INSERT INTO smart_perf_testing_user_answer
                                    (ATTEMPT_ID, QUESTION_ID, OPTION_ID, USER_TEXT, IS_CORRECT, AI_COMMENT)
                                    VALUES
                                    ({$attemptId}, {$questionId}, NULL, '" . $DB->ForSql($userText) . "', '{$isCorrectFlag}', '" . $DB->ForSql($aiComment) . "')
                                ");
                            }
                            else
                            {
                                // Для SINGLE/MULTI выбираем опцию
                                $options = $optionsData[$questionId] ?? [];
                                if (count($options) > 0)
                                {
                                    // Выбираем правильную или неправильную опцию
                                    $selectedOption = null;
                                    foreach ($options as $opt)
                                    {
                                        if ($isCorrectAnswer && $opt['IS_CORRECT'] === 'Y')
                                        {
                                            $selectedOption = $opt;
                                            break;
                                        }
                                        elseif (!$isCorrectAnswer && $opt['IS_CORRECT'] === 'N')
                                        {
                                            $selectedOption = $opt;
                                            break;
                                        }
                                    }

                                    if ($selectedOption)
                                    {
                                        $DB->Query("
                                            INSERT INTO smart_perf_testing_user_answer
                                            (ATTEMPT_ID, QUESTION_ID, OPTION_ID, USER_TEXT, IS_CORRECT, AI_COMMENT)
                                            VALUES
                                            ({$attemptId}, {$questionId}, {$selectedOption['ID']}, NULL, '{$isCorrectFlag}', NULL)
                                        ");
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    setSmartPerfTestingUpdaterVersion(2);
}



// ============================================================================
// Миграция 5: Добавление теста 'Оптимизация SQL-запросов и индексов (практический курс)'
// ============================================================================
if ($currentVersion < 5)
{
    if ($updater->canUpdateDatabase() && $updater->TableExists('smart_perf_testing_test'))
    {
        // Проверяем, есть ли уже этот тест
        $existingTest = $DB->Query("SELECT ID FROM smart_perf_testing_test WHERE NAME = 'SQL, PHP и кэширование' LIMIT 1");

        if (!$existingTest->Fetch())
        {
            // Создаем объединённый тест
            $DB->Query("
                INSERT INTO smart_perf_testing_test
                (NAME, DESCRIPTION, ACTIVE, DATE_CREATE, PASSING_SCORE, DURATION, ALLOWED_INCORRECT_ATTEMPTS,
                 UNLIMITED_FREE_ATTEMPTS, ALLOW_OVERDUE_WITH_PENALTY, SHOW_AI_COMMENTS, SHOW_AI_COMMENTS_IN_RESULTS,
                 SHOW_USER_ANSWERS, SAVE_ADMIN_AI_COMMENT, MAX_ATTEMPTS, RESET_ATTEMPTS_PERIOD, QUESTIONS_LIMIT, 
                 RANDOMIZE_QUESTIONS, RANDOMIZE_OPTIONS)
                VALUES (
                    'SQL, PHP и кэширование',
                    'Комплексный тест по оптимизации SQL-запросов, PHP и кэширования в Bitrix',
                    'Y',
                    NOW(),
                    70,
                    60,
                    3,
                    'N',
                    'Y',
                    'Y',
                    'Y',
                    'Y',
                    'Y',
                    3,
                    0,
                    15,
                    'Y',
                    'Y'
                )
            ");

            $testId = $DB->LastID();

            if ($testId > 0)
            {

                // =======================================================
                // 15 ВОПРОСОВ по SQL (Миграция 3)
                // =======================================================


                // ========================================================
                // Вопрос 1: Можно ли улучшить производительность запроса?
                // ========================================================
                $q1Text = <<<'EOT'
**Можно ли улучшить производительность запроса?**

**Структура таблицы:**

```sql
CREATE TABLE b_disk_volume
(
    ID int(11) not null auto_increment,
    INDICATOR_TYPE varchar(255) not null,
    OWNER_ID int(11) not null default 0,
    CREATE_TIME datetime not null,
    PERCENT DECIMAL(18,4) not null default 0,
    STORAGE_ID int(11) null default null,
    MODULE_ID varchar(255) null default null,
    FOLDER_ID int(11) null default null,
    PARENT_ID int(11) null default null,
    USER_ID int(11) null default null,
    GROUP_ID int(11) null default null,
    ENTITY_TYPE varchar(255) null default null,
    ENTITY_ID varchar(255) null default null,
    IBLOCK_ID int(11) null default null,
    TYPE_FILE int(11) null default null,
    DROPPED_VERSION_COUNT BIGINT not null default 0,
    DROPPED_FOLDER_COUNT BIGINT not null default 0,
    DATA TEXT NULL,
    LAST_FILE_ID int(11) null default null,
    FAIL_COUNT int(11) not null default 0,
    LAST_ERROR varchar(255) null default null,

    PRIMARY KEY (ID),
    KEY IX_DISK_VL_1 (OWNER_ID, STORAGE_ID, INDICATOR_TYPE),
    KEY IX_DISK_VL_2 (OWNER_ID, INDICATOR_TYPE),
    KEY IX_DISK_VL_3 (OWNER_ID, AGENT_LOCK)
);
```

**Запрос:**

```sql
DELETE FROM b_disk_volume WHERE STORAGE_ID = 420478;
```

**Задание:**

Оцените оптимальность запроса с точки зрения нагрузки на базу данных.
EOT;

                $q1Ref = <<<'EOT'
Запрос не оптимален, так как текущая фильтрация не использует индексы и сканирует всю таблицу.
Для решения проблемы необходимо:

добавить индекс для поля STORAGE_ID или отредактировать один из текущих индексов и переместить STORAGE_ID на первую позицию слева.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q1Text) . "',
                        'FREE',
                        100,
                        '" . $DB->ForSql($q1Ref) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 2: При каких условиях в запросе будет использован индекс?
                // ========================================================
                $q2Text = <<<'EOT'
**При каких условиях в запросе будет использован индекс?**

```sql
ALTER TABLE b_some_table ADD INDEX `ix_some_table_index` (`RESPONSIBLE_ID`, `TYPE_ID`, `ENT_COUNT`);
```

**Запросы:**

1. `WHERE RESPONSIBLE_ID > 15`
2. `WHERE TYPE_ID = 2`
3. `WHERE RESPONSIBLE_ID = 15 AND TYPE_ID > 2`
4. `WHERE RESPONSIBLE_ID > 10 AND TYPE_ID = 2`
5. `WHERE TYPE_ID = 2 AND ENT_COUNT > 12`
6. `WHERE RESPONSIBLE_ID = 15 AND TYPE_ID = 2 AND ENT_COUNT = 12`
7. `WHERE RESPONSIBLE_ID = 15 AND TYPE_ID IN (1, 2, 6) AND ENT_COUNT > 12`
8. `WHERE RESPONSIBLE_ID = 15 AND TYPE_ID > 3 AND ENT_COUNT = 12`
9. `WHERE RESPONSIBLE_ID = 15 AND ENT_COUNT = 12`

**Задание:**

Даны запросы, содержащие различные условия выборок по полям RESPONSIBLE_ID, TYPE_ID, ENT_COUNT. Для каждого запроса укажите, как будет использован индекс ix_some_table_index: полностью использован, использован частично, не использован.
Кратко обоснуйте, почему вы так считаете в каждом случае.

Структура ответа должна соответствовать примеру:

```text
Предположим, есть 3 запроса:

1. WHERE A = 12
2. WHERE C IN (5, 7)
3. WHERE произвольный фильтр_1
4. WHERE произвольный фильтр_2

Тогда в ответе мы пишем:

1) WHERE A = 12
Индекс используется полностью для указанных полей., потому что...

2) WHERE C IN (5, 7).
Индекс вообще не используется, потому что...

3) WHERE произвольный фильтр_1
Индекс используется частично, потому что при фильтрации по запросу будут использованы поля из индекса [поля], так как...

4) WHERE произвольный фильтр_2
Индекс используется частично, потому что при фильтрации по запросу будут использованы поля из индекса [поля], так как...
```
EOT;

                $q2Ref = <<<'EOT'
WHERE RESPONSIBLE_ID > 15 Индекс используется полностью для указанных полей, потому что фильтрация идёт только по первому полю индекса и неравенство не мешает его использовать

WHERE TYPE_ID = 2 Индекс вообще не используется, потому что первым полем в составном индексе является RESPONSIBLE_ID. При отсутствии условия на RESPONSIBLE_ID нарушается левосторонний принцип использования индекса.

WHERE RESPONSIBLE_ID = 15 AND TYPE_ID > 2 Индекс используется полностью для указанных полей, так как в фильтра левостороннее соответствие и неравенство останавливается использование индекса как раз на TYPE_ID

WHERE RESPONSIBLE_ID > 10 AND TYPE_ID = 2 Индекс используется частично, потому что при фильтрации по запросу будет использовано поле из индекса [RESPONSIBLE_ID], так как неравенство (диапазон) по полю RESPONSIBLE_ID прекращает дальнейшую эффективную фильтрацию по индексу для поля TYPE_ID.

WHERE TYPE_ID = 2 AND ENT_COUNT= 12 Индекс вообще не используется, потому что первым полем в составном индексе является RESPONSIBLE_ID. При отсутствии условия на RESPONSIBLE_ID в запросе нарушается левосторонний принцип использования индекса.

WHERE RESPONSIBLE_ID = 15 AND TYPE_ID = 2 AND ENT_COUNT= 12 Индекс используется полностью. Все поля индекса участвуют.

WHERE RESPONSIBLE_ID = 15 AND TYPE_ID IN (1, 2, 6) AND ENT_COUNT= 12 Индекс используется полностью, все поля участвуют в индексе, IN не ломает дальнейшее использование индекса.

WHERE RESPONSIBLE_ID = 15 AND TYPE_ID > 3 AND ENT_COUNT= 12 Индекс используется частично, потому что при фильтрации по запросу будут использованы поля из индекса [RESPONSIBLE_ID, TYPE_ID], так как неравенство (диапазон) по полю TYPE_ID прекращает дальнейшую эффективную фильтрацию по индексу для поля ENT_COUNT.

WHERE RESPONSIBLE_ID = 15 AND ENT_COUNT= 12 Индекс используется частично, потому что при фильтрации по запросу будет использовано поле из индекса [RESPONSIBLE_ID], так как далее отсутствует фильтрация по полю TYPE_ID. Из-за пропуска TYPE_ID нарушается последовательность полей в индексе.
EOT;

                $q2Rules = <<<'EOT'
Для правильного ответа структура ответа не важна.
Важно:

- правильно указать где индексы будут использоваться полностью, частично и вообще не использоваться.
- Верно указать основной смысл причины для примеров, где:
1) индексы будут применяться частично (и указать какие поля в индексе будут использоваться)
2) вообще не используются.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q2Text) . "',
                        'FREE',
                        200,
                        '" . $DB->ForSql($q2Ref) . "',
                        '" . $DB->ForSql($q2Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 3: Предложите индекс для запроса
                // ========================================================
                $q3Text = <<<'EOT'
**Предложите индекс для запроса**

**Запрос:**

```sql
SELECT * FROM b_iblock_element WHERE B = 3 ORDER BY A DESC LIMIT 10;
```

**Задание:**

Напишите в формате:

```sql
ALTER TABLE b_iblock_element ADD INDEX ix_iblock_element (...)
```
EOT;

                $q3Ref = <<<'EOT'
Оптимальный индекс будет по полям B и A.
Пример:
ALTER TABLE b_iblock_element ADD INDEX ix_iblock_element (B, A)
EOT;

                $q3Rules = "Как альтернативный вариант эталонного ответа, так же подходит запись вида [B, A] или любая иная, отражающая главный смысл. Главное соблюсти последовательность индексов.";

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q3Text) . "',
                        'FREE',
                        300,
                        '" . $DB->ForSql($q3Ref) . "',
                        '" . $DB->ForSql($q3Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 4: Как индекс будет использоваться в запросах?
                // ========================================================
                $q4Text = <<<'EOT'
**Как индекс будет использоваться в запросах?**

В таблице b_table есть индекс KEY IX_TABLE_STATUS_COUNT (STATUS_ID, COUNT).

Для каждого из следующих запросов укажите, как этот индекс будет использован: полностью использован, использован частично, не использован.
Кратко обоснуйте, почему вы так считаете в каждом случае.

**Запросы:**

1. `ORDER BY STATUS_ID`
2. `ORDER BY DATE_INSERT`
3. `WHERE STATUS_ID IN ('N', 'P') ORDER BY DATE_INSERT`
4. `WHERE STATUS_ID = 'N' ORDER BY DATE_INSERT`
5. `ORDER BY STATUS_ID DESC, DATE_INSERT DESC`
6. `WHERE STATUS_ID > 'A' ORDER BY STATUS_ID DESC`
7. `WHERE STATUS_ID > 'A' ORDER BY DATE_INSERT DESC`
8. `ORDER BY STATUS_ID ASC, DATE_INSERT DESC`

Структура ответа должна соответствовать примеру:

```text
Предположим, есть 3 запроса:

1. WHERE A = 12
2. WHERE C IN (5, 7)
3. WHERE произвольный фильтр_1
4. WHERE произвольный фильтр_2

Тогда в ответе мы пишем:

1) WHERE A = 12
Индекс используется полностью

2) WHERE C IN (5, 7).
Индекс вообще не используется, потому что...

3) WHERE произвольный фильтр_1
Индекс используется частично, потому что при фильтрации по запросу будут использованы поля из индекса [поля], так как...

4) WHERE произвольный фильтр_2
Индекс используется частично, потому что при фильтрации по запросу будут использованы поля из индекса [поля], так как...
```
EOT;

                $q4Ref = <<<'EOT'
ORDER BY STATUS_ID
Индекс используется полностью

ORDER BY DATE_INSERT
Индекс вообще не используется, потому что первым полем в составном индексе (STATUS_ID, DATE_INSERT) является STATUS_ID. При отсутствии условия на STATUS_ID в WHERE или ORDER BY нарушается левосторонний принцип.

WHERE STATUS_ID IN ('N', 'P') ORDER BY DATE_INSERT
Индекс используется частично, потому что при выполнении запроса будет использовано поле из индекса [STATUS_ID] для фильтрации. Однако индекс не может быть использован для сортировки по полю [DATE_INSERT], так как оператор IN нарушает непрерывный порядок записей.

WHERE STATUS_ID = 'N' ORDER BY DATE_INSERT
Индекс используется полностью.

ORDER BY STATUS_ID DESC, DATE_INSERT DESC
Индекс используется полностью.

WHERE STATUS_ID > 'A' ORDER BY STATUS_ID DESC
Индекс используется полностью.

WHERE STATUS_ID > 'A' ORDER BY DATE_INSERT DESC
Индекс используется частично, потому что при выполнении запроса будет использовано поле из индекса [STATUS_ID] для фильтрации по диапазону. Однако индекс не может быть использован для сортировки по полю [DATE_INSERT] из-за диапазона на другом поле.

ORDER BY STATUS_ID ASC, DATE_INSERT DESC
Индекс используется частично, потому что при выполнении запроса будет использовано поле из индекса [STATUS_ID] для сортировки по возрастанию, так как разное направление сортировки для полей индекса.
EOT;

                $q4Rules = <<<'EOT'
Для правильного ответа структура ответа не важна.
Важно:

- правильно указать где индексы будут использоваться полностью, частично и вообще не использоваться.
- Верно указать основной смысл причины для запросов где:
1) индексы будут применяться частично (и указать какие поля в индексе будут использоваться)
2) вообще не используются.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q4Text) . "',
                        'FREE',
                        400,
                        '" . $DB->ForSql($q4Ref) . "',
                        '" . $DB->ForSql($q4Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 5: Предложите индексы для запроса ниже
                // ========================================================
                $q5Text = <<<'EOT'
**Предложите индексы для запроса ниже**

**Запрос:**

```
SELECT
    *
FROM
    b_some_table AS st
    LEFT JOIN b_some_table_history AS sth ON sth.OWNER_ID = st.ID
WHERE
    st.ASSIGNED_BY_ID = 42
```

**Задание:**

Для представленного запроса укажите список полей, по которым нужно добавить индексы, чтобы улучшить производительность запроса.
EOT;

                $q5Ref = <<<'EOT'
Подойдут следующие индексы:

Для таблицы b_some_table индекс по полю [ASSIGNED_BY_ID]
Для таблицы b_some_table_history индекс по полю [OWNER_ID]
EOT;

                $q5Rules = <<<'EOT'
Для правильного ответа обязательно требуется указать индексы и для таблицы b_some_table и для таблицы b_some_table_history.
В ответе не важна последовательность таблиц.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q5Text) . "',
                        'FREE',
                        500,
                        '" . $DB->ForSql($q5Ref) . "',
                        '" . $DB->ForSql($q5Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 6: Оцените оптимальность запроса к b_crm_deal
                // ========================================================
                $q6Text = <<<'EOT'
**Оцените оптимальность запроса к b_crm_deal**

**Дана таблица:**

```sql
CREATE TABLE b_crm_deal
(
    ID INT (18) UNSIGNED NOT NULL AUTO_INCREMENT,
    DATE_CREATE DATETIME NULL,
    DATE_MODIFY DATETIME NULL,
    CREATED_BY_ID INT (18) UNSIGNED NOT NULL,
    LEAD_ID INT (18) UNSIGNED DEFAULT NULL,
    PRIMARY KEY (ID),
    INDEX IX_DEAL_2 (DATE_CREATE, DATE_MODIFY),
    INDEX IX_DEAL_15 (LEAD_ID)
);
```

**По этой таблице выполняется запрос:**

```sql
SELECT ID, LEAD_ID FROM b_crm_deal WHERE LEAD_ID = 1 OR LEAD_ID = 2 OR LEAD_ID = 3
```

**Задание:**

Оцените, является ли этот запрос оптимальным с точки зрения производительности. 
Кратко обоснуйте свое мнение. Если запрос не оптимален, напишите оптимальный вариант запроса
EOT;

                $q6Ref = <<<'EOT'
Запрос не оптимален. Использование OR может привести к index merge или полному сканированию таблицы, так как усложняет использование единого индекса. Рекомендуется заменить OR на оператор IN.
Правильный вариант:
`SELECT ID, LEAD_ID FROM b_crm_deal WHERE LEAD_ID IN (1, 2, 3)`
EOT;

                $q6Rules = <<<'EOT'
Ответ обязательно должен содержать:

- Указание на то, что OR лучше заменить на IN.
- Пример исправленного запроса с использованием IN.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q6Text) . "',
                        'FREE',
                        600,
                        '" . $DB->ForSql($q6Ref) . "',
                        '" . $DB->ForSql($q6Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 7: Оцените оптимальность запросов к b_test_table
                // ========================================================
                $q7Text = <<<'EOT'
**Оцените оптимальность запросов к b_test_table**

**Дана таблица:**

```sql
CREATE TABLE b_test_table
(
    ID int(11) not null auto_increment,
    TITLE varchar(255) not null,
    OWNER_ID int(11) not null default 0,
    CREATE_TIME datetime not null,
    PRIMARY KEY (ID),
    KEY IX_TEST_1 (OWNER_ID, TITLE),
    KEY IX_TEST_2 (TITLE)
);
```

**По этой таблице выполняются запросы:**

**Первый запрос:**

```sql
SELECT OWNER_ID, TITLE
FROM b_test_table
WHERE OWNER_ID = 420478 AND TITLE = "Грузоперевозки";
```

**Второй запрос:**

```sql
SELECT TITLE FROM b_test_table
WHERE TITLE LIKE "Кондиц%";
```

**Задание:**

Оцените, является ли каждый из этих запросов оптимальным с точки зрения производительности. 
Кратко обоснуйте свое мнение. Если какой-то из запросов не оптимален, предложите оптимальный вариант.
EOT;

                $q7Ref = <<<'EOT'
Оба запроса оптимальны.
Первый запрос использует составной индекс IX_TEST_1 (OWNER_ID, TITLE), который подходит под условия равенства и полностью покрывает выбираемые поля.
Второй запрос использует индекс IX_TEST_2 (TITLE) или вторую часть IX_TEST_1 (в зависимости от оптимизатора, но IX_TEST_2 вероятнее), так как LIKE по префиксу ("Кондиц%") поддерживает работу с B-Tree индексами.
EOT;

                $q7Rules = <<<'EOT'
Пользователь должен указать, что оба запроса оптимальны/корректны.
Допустимо отсутствие упоминания работы префиксного поиска и отсутствия причины, почему они оптимальны.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q7Text) . "',
                        'FREE',
                        700,
                        '" . $DB->ForSql($q7Ref) . "',
                        '" . $DB->ForSql($q7Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 8: Что такое покрывающий индекс?
                // ========================================================
                $q8Text = <<<'EOT'
**Что такое покрывающий индекс?**

**Дана таблица:**

```sql
CREATE TABLE b_disk_volume
(
    ID int(11) not null auto_increment,
    INDICATOR_TYPE varchar(255) not null,
    OWNER_ID int(11) not null default 0,
    CREATE_TIME datetime not null,
    PERCENT DECIMAL(18,4) not null default 0,
    STORAGE_ID int(11) null default null,
    MODULE_ID varchar(255) null default null,
    FOLDER_ID int(11) null default null,
    PARENT_ID int(11) null default null,
    USER_ID int(11) null default null,
    GROUP_ID int(11) null default null,
    ENTITY_TYPE varchar(255) null default null,
    ENTITY_ID varchar(255) null default null,
    IBLOCK_ID int(11) null default null,
    TYPE_FILE int(11) null default null,
    DROPPED_VERSION_COUNT BIGINT not null default 0,
    DROPPED_FOLDER_COUNT BIGINT not null default 0,
    DATA TEXT NULL,
    LAST_FILE_ID int(11) null default null,
    FAIL_COUNT int(11) not null default 0,
    LAST_ERROR varchar(255) null default null,

    PRIMARY KEY (ID),
    KEY IX_DISK_VL_1 (STORAGE_ID, MODULE_ID, FOLDER_ID)
);
```

**Задание:**

1. Объясните, что такое покрывающий индекс.
2. Напишите в чем преимущества использования покрывающего индекса по сравнению с обычным индексом.
3. Напишите пример запроса, который будет использовать `IX_DISK_VL_1` как покрывающий индекс.
4. Для запроса 
`SELECT INDICATOR_TYPE FROM b_disk_volume WHERE OWNER_ID = 5 AND GROUP_ID = 12` 
напишите индекс в формате `ALTER TABLE b_disk_volume ADD INDEX ix_disk_volume (...)` который будет покрывающим.
EOT;

                $q8Ref = <<<'EOT'
1. Покрывающий индекс - Покрывающий индекс — это индекс, который содержит все столбцы, необходимые для выполнения конкретного запроса (как для условия WHERE, так и для выборки в SELECT).

2. Преимущество: Снижение нагрузки на ввод-вывод (I/O) и увеличение скорости. Запрос читает только данные индекса, без обращения к основной таблице.

3. Пример запроса с IX_DISK_VL_1 как покрывающим:
SELECT FOLDER_ID FROM b_disk_volume WHERE STORAGE_ID = 123 AND MODULE_ID = 'main'

4. Покрывающий индекс для запроса:
ALTER TABLE b_disk_volume ADD INDEX ix_disk_volume (OWNER_ID, GROUP_ID, INDICATOR_TYPE)
EOT;

                $q8Rules = <<<'EOT'
В ответе обязательно должно быть (порядок не важен):
- Определение покрывающего индекса
- Преимущество использования (может быть отражено в определении в том числе и не требоваться отдельно)
- Пример запроса для IX_DISK_VL_1
- Пример ALTER TABLE для создания покрывающего индекса

Определение и преимущество должны содержать суть: "все данные берутся из индекса, без обращения к основной таблице".

Пример запроса должен использовать ТОЛЬКО поля из IX_DISK_VL_1, однако, не обязательно все. 
Допускается вариант вроде SELECT MODULE_ID FROM b_disk_volume WHERE STORAGE_ID = 123, главное, чтобы индекс IX_DISK_VL_1 был покрывающим для запроса, который напишет пользователь в ответе

Пример ALTER TABLE должен содержать поля OWNER_ID, GROUP_ID и INDICATOR_TYPE в правильном, для использования составного индекса, порядке.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q8Text) . "',
                        'FREE',
                        800,
                        '" . $DB->ForSql($q8Ref) . "',
                        '" . $DB->ForSql($q8Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 9: Как много первичных и уникальных индексов? (TYPE = MULTI)
                // ========================================================
                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '**Как много первичных и уникальных индексов можно указать в рамках таблицы?**',
                        'MULTI',
                        900,
                        '3',
                        1
                    )
                ");

                $question9Id = $DB->LastID();

                if ($question9Id > 0) {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES
                        ({$question9Id}, 'Один первичный и Один уникальный', 'N', 100),
                        ({$question9Id}, 'Множество первичных и Множество уникальных', 'N', 200),
                        ({$question9Id}, 'Один первичный и Множество уникальных', 'Y', 300),
                        ({$question9Id}, 'Множество первичных и один уникальный', 'N', 400)
                    ");
                }

                // ========================================================
                // Вопрос 10: Укажите составные индексы из таблицы (TYPE = MULTI)
                // ========================================================
                $q10Text = <<<'EOT'
**Укажите составные индексы из таблицы**

```sql
CREATE TABLE user (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL,
    passport VARCHAR(20) NOT NULL,
    description TEXT NOT NULL,

    PRIMARY KEY (ID),
    KEY "IX_user_1" (email, passport),
    KEY "IX_user_2" (email),
    UNIQUE KEY "IX_user_uniq_1" (passport, email),
    FULLTEXT KEY "IX_user_fulltext_1" (email, description),
    FULLTEXT KEY "IX_user_fulltext_2" (description)
);
```
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q10Text) . "',
                        'MULTI',
                        1000,
                        '2,4,5',
                        1
                    )
                ");

                $question10Id = $DB->LastID();

                if ($question10Id > 0) {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES
                        ({$question10Id}, 'PRIMARY KEY (ID)', 'N', 100),
                        ({$question10Id}, 'KEY \"IX_user_1\" (email, passport)', 'Y', 200),
                        ({$question10Id}, 'KEY \"IX_user_2\" (email)', 'N', 300),
                        ({$question10Id}, 'UNIQUE KEY \"IX_user_uniq_1\" (passport, email)', 'Y', 400),
                        ({$question10Id}, 'FULLTEXT KEY \"IX_user_fulltext_1\" (email, description)', 'Y', 500),
                        ({$question10Id}, 'FULLTEXT KEY \"IX_user_fulltext_2\" (description)', 'N', 600)
                    ");
                }

                // ========================================================
                // Вопрос 11: Какие запросы будут выполняться без FILESORT? (TYPE = MULTI)
                // ========================================================
                $q11Text = <<<'EOT'
**Какие запросы будут выполняться без FILESORT?**

Для таблицы имеется индекс:

```sql
CREATE INDEX idx_some_table_ext_sort ON b_some_table (ETX_ID, SORT);
```

Какие из указанных запросов будут использовать индекс для сортировки?
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q11Text) . "',
                        'MULTI',
                        1100,
                        '1,3,5',
                        1
                    )
                ");

                $question11Id = $DB->LastID();

                if ($question11Id > 0) {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES
                        ({$question11Id}, 'SELECT * FROM b_some_table ORDER BY ETX_ID;', 'Y', 100),
                        ({$question11Id}, 'SELECT * FROM b_some_table ORDER BY SORT;', 'N', 200),
                        ({$question11Id}, 'SELECT * FROM b_some_table WHERE ETX_ID = 5 ORDER BY SORT;', 'Y', 300),
                        ({$question11Id}, 'SELECT * FROM b_some_table ORDER BY SORT, ETX_ID;', 'N', 400),
                        ({$question11Id}, 'SELECT * FROM b_some_table ORDER BY ETX_ID, SORT;', 'Y', 500)
                    ");
                }

                // ========================================================
                // Вопрос 12: Какие запросы НЕ будут использовать индекс эффективно? (TYPE = MULTI)
                // ========================================================
                $q12Text = "**12. Какие запросы НЕ будут использовать индекс эффективно?**";

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q12Text) . "',
                        'MULTI',
                        1200,
                        '1,2,4,5,6,7,9',
                        1
                    )
                ");

                $question12Id = $DB->LastID();

                if ($question12Id > 0) {
                    $DB->Query("
                        INSERT INTO smart_perf_testing_option (QUESTION_ID, TEXT, IS_CORRECT, SORT)
                        VALUES
                        ({$question12Id}, 'WHERE name LIKE \"%Ivan\";', 'Y', 100),
                        ({$question12Id}, 'WHERE EMAIL LIKE \"%@company.ru%\";', 'Y', 200),
                        ({$question12Id}, 'WHERE NAME LIKE \"Сергей%\";', 'N', 300),
                        ({$question12Id}, 'WHERE LOWER(LOGIN) = \"admin\"', 'Y', 400),
                        ({$question12Id}, 'WHERE YEAR(DATE_REGISTER) = 2024', 'Y', 500),
                        ({$question12Id}, 'WHERE LOGIN REGEXP \"^admin[0-9]+\"', 'Y', 600),
                        ({$question12Id}, 'WHERE PERSONAL_BIRTHDAY + INTERVAL 18 YEAR < NOW()', 'Y', 700),
                        ({$question12Id}, 'WHERE PRICE > 1000 * 1.2', 'N', 800),
                        ({$question12Id}, 'WHERE DATE_CREATE < DATE_MODIFY', 'Y', 900)
                    ");
                }

                // ========================================================
                // Вопрос 13: Есть ли проблемы в данном запросе?
                // ========================================================
                $q13Text = <<<'EOT'
**Есть ли проблемы в данном запросе?**

**Дана таблица:**

```sql
CREATE TABLE b_crm_deal
(
    ID INT (18) UNSIGNED NOT NULL AUTO_INCREMENT,
    DATE_CREATE DATETIME NULL,
    DATE_MODIFY DATETIME NULL,
    CATEGORY_ID INT (18) UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ID),
    INDEX IX_DEAL_31 (CATEGORY_ID, STAGE_ID, IS_RECURRING),
    INDEX IX_DEAL_32 (CATEGORY_ID, STAGE_SEMANTIC_ID, IS_RECURRING, STAGE_ID),
    INDEX IX_DEAL_33 (STAGE_ID, CATEGORY_ID, STAGE_SEMANTIC_ID)
);
```

**Таблица содержит 500 000 записей.**

**Для таблицы был сделан EXPLAIN запроса:**

```sql
EXPLAIN
SELECT ID, CATEGORY_ID, TITLE
FROM b_crm_deal
WHERE CATEGORY_ID = 1
```

**Результат EXPLAIN:**

```json
{
    "query_block": {
        "select_id": 1,
        "cost_info": {
            "query_cost": "35641.20"
        },
        "table": {
            "table_name": "b_crm_deal",
            "access_type": "ref",
            "possible_keys": [
                "IX_DEAL_31",
                "IX_DEAL_32"
            ],
            "key": "IX_DEAL_31",
            "used_key_parts": [
                "CATEGORY_ID"
            ],
            "key_length": "4",
            "ref": [
                "const"
            ],
            "rows_examined_per_scan": 237608,
            "rows_produced_per_join": 237608,
            "filtered": "100.00",
            "cost_info": {
                "read_cost": "11880.40",
                "eval_cost": "23760.80",
                "prefix_cost": "35641.20",
                "data_read_per_join": "1G"
            },
            "used_columns": [
                "ID",
                "TITLE",
                "CATEGORY_ID"
            ]
        }
    }
}
```

**Задание:**

Проанализируйте результаты EXPLAIN. Какие проблемы с точки зрения нагрузки вы видите? 
EOT;

                $q13Ref = <<<'EOT'
В указанном EXPLAIN видно rows_examined_per_scan или rows_produced_per_join, в которых 237608 записей. Это почти половина от всего количества, что достаточно много и лучше пересмотреть логику запроса.
Так же в data_read_per_join указано 1G, это достаточно много. А причина в том, что поле CATEGORY_ID малоселективное и выбирает слишком много данных.
EOT;

                $q13Rules = <<<'EOT'
Суть ответа должна сводиться к тому, что данный фильтр не оптимален, так как выбирает много данных из БД (как строк, так и их размер). В ответе допустимо указать что-то одно или написать похожее по смыслу.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q13Text) . "',
                        'FREE',
                        1300,
                        '" . $DB->ForSql($q13Ref) . "',
                        '" . $DB->ForSql($q13Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 14: Сравните оптимальность выполнения запросов
                // ========================================================
                $q14Text = <<<'EOT'
**Сравните оптимальность выполнения запросов**

Есть индекс `KEY (customer_id, order_date)`. 

Какой из запросов будет использовать индекс эффективнее (задействует обе колонки) и почему?

**Запрос А:**

```sql
SELECT * FROM orders
WHERE customer_id IN (10, 11, 12) AND order_date > '2025-01-01';
```

**Запрос B:**

```sql
SELECT * FROM orders
WHERE customer_id BETWEEN 10 AND 20 AND order_date = '2025-01-01';
```
EOT;

                $q14Ref = <<<'EOT'
Запрос A (IN) будет эффективнее.
Причина: BETWEEN (диапазон) на первой колонке customer_id останавливает использование индекса для следующих колонок. Колонка order_date в индексе использоваться не будет. Конструкция IN (с небольшим списком) может быть оптимизирована как набор равенств, что позволяет продолжить использование индекса для order_date.
EOT;

                $q14Rules = "Нужно выбрать Запрос A и пояснить, что IN не прерывает индекс. Опционально можно указать про прерывание работы индекса на диапазонах (BETWEEN) в B, но это не обязательно";

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q14Text) . "',
                        'FREE',
                        1400,
                        '" . $DB->ForSql($q14Ref) . "',
                        '" . $DB->ForSql($q14Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 15: Оцените оптимальность запроса к orders
                // ========================================================
                $q15Text = <<<'EOT'
**Оцените оптимальность запроса к orders**

**Дан запрос:**

```sql
SELECT deal_id FROM orders ORDER BY YEAR(order_date) DESC;
```

**Задание:**

Оцените, является ли этот запрос оптимальным с точки зрения производительности. 
Кратко обоснуйте свое мнение. Если запрос не оптимален, предложите оптимальный вариант.
EOT;

                $q15Ref = "Запрос не оптимален. Использование функции YEAR() в сортировке не позволяет использовать обычный индекс по order_date, так как значение вычисляется \"на лету\". Для оптимизации можно использовать виртуальную колонку с индексом или изменить логику запроса, чтобы избежать функции в ORDER BY.";

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q15Text) . "',
                        'FREE',
                        1500,
                        '" . $DB->ForSql($q15Ref) . "',
                        1
                    )
                ");


                // =======================================================
                // 10 ВОПРОСОВ по Кэшированию (Миграция 4)
                // =======================================================

                // ========================================================
                // Вопрос 16: Cache Hit Ratio
                // ========================================================
                $q16Text = <<<'EOT'
**Cache Hit Ratio**

На проекте настроен Redis-кэш. В административной панели отображается метрика: Hit Ratio: 15%.

Вопрос:

* Что означает данная метрика?
* Является ли это значение проблемой?
* Какие могут быть причины такого низкого значения (минимум 3 ВЕРНЫХ варианта)?
EOT;

                $q16Ref = <<<'EOT'
Hit Ratio 15% означает, что только 15% запросов к кэшу находят данные (Cache Hit), а 85% запросов приводят к Cache Miss и обращению к БД или другому источнику истины.

Да, это проблема. Оптимальный Hit Ratio должен быть выше 80-90%. При 15% кэш практически не работает.

Возможные причины:
- Слишком короткий TTL (данные устаревают быстрее, чем к ним обращаются повторно).
- Слишком частая инвалидация кэша (например, "широкая" привязка к таблице через ORM-кэш).
- Неправильные ключи кэша (каждый запрос генерирует уникальный ключ).
- Недостаточный объем памяти Redis (происходят Evictions — вытеснения).
- Кэширование редко запрашиваемых данных.
EOT;

                $q16Rules = <<<'EOT'
Последовательность пунктов в ответе не важна.
В ответе должно быть:
1) Правильное объяснение метрики (процент попаданий).
2) Указание на то, что 15% — это плохо и кэш почти не не работает
3) Хотя бы 3 возможные причины из списка (возможны и другие причины, если они соответствуют истине)
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q16Text) . "',
                        'FREE',
                        1600,
                        '" . $DB->ForSql($q16Ref) . "',
                        '" . $DB->ForSql($q16Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 17: Оцените корректность кода (кэш с TTL и директорией)
                // ========================================================
                $q17Text = <<<'EOT'
**Оцените корректность кода**

Разработчик создаёт кэш для метода. Он использует такой код:
```
function getDealByUserId($key, $user_id)
{
    $cache_key = 'cache_key_' . $user_id;
    $cacheDir = '/crm/deal/';
    $cache = Bitrix\Main\Data\Cache::createInstance();
    $taggedCache = Application::getInstance()->getTaggedCache();

    if ($cache->initCache(60, $cache_key , $cacheDir))
    {
        $data = $cache->getVars();
    }
    elseif ($cache->startDataCache())
    {
    	$data = getSomeData();

    	$taggedCache->startTagCache($cacheDir);

    	$taggedCache->registerTag('crm_deal_' . $user_id);
    	$taggedCache->endTagCache();
    	$cache->endDataCache($data);
    }
}
```

Оцените, является ли этот код оптимальным с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант
EOT;

                $q17Ref = <<<'EOT'
Здесь 2 основные проблемы:
1) Все ключи находятся в одной директории /crm/deal/, поэтому удаления одного ключа по тэгу удалит все остальные ключи
2) TTL слишком маленький, его нужно увеличить

Решением будет:
1) Увеличить TTL хотя бы до 1 часа или больше
2) Использовать шардирование (разбиение) по поддиректориям на основе хеша:
Пример кода:

function getDealByUserId($key, $user_id)
{
    $cache_key = 'cache_key_' . $user_id;
    $cacheDir = '/crm/deal/' . substr(md5($cache_key), 2, 2) . '/' . $cache_key . '/';
    $cache = Bitrix\Main\Data\Cache::createInstance();
    $taggedCache = Application::getInstance()->getTaggedCache();

    if ($cache->initCache(3600, $cache_key , $cacheDir))
    {
        $data = $cache->getVars();
    }
    elseif ($cache->startDataCache())
    {
    	$data = getSomeData();

    	$taggedCache->startTagCache($cacheDir);

    	$taggedCache->registerTag('crm_deal_' . $user_id);
    	$taggedCache->endTagCache();
    	$cache->endDataCache($data);
    }
}
EOT;

                $q17Rules = <<<'EOT'
В ответе должно обязательно фигурировать (последовательность не важна):
1) TTL кэша слишком маленький и его требуется увеличить хотя бы до 1 часа или больше
2) Должно быть указано про некорректность складывания всех ключей в одну директорию
3) Написать оптимальный вариант кода. Он не обязательно должен соответствовать коду из эталона и может быть написан в сокращенной версии. Главное, чтобы там был исправлен TTL и формирования директории для кэширования.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q17Text) . "',
                        'FREE',
                        1700,
                        '" . $DB->ForSql($q17Ref) . "',
                        '" . $DB->ForSql($q17Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 18: ORM-кэш с EventTable
                // ========================================================
                $q18Text = <<<'EOT'
**Оцените корректность кода**

Разработчик использовал код. Однако, в ходе диагностики выяснилось, что hit ratio кэша близится к нулю.
Предположите причину и вариант исправления.

```
$query = EventTable::query()
    ->setFilter([
        "=EVENT_ID" => $id,
        "=EVENT_TYPE" => "3"
    ])
    ->setCacheTtl(86400)
```
EOT;

                $q18Ref = <<<'EOT'
Причина: Судя по названию таблицы, это таблица событий, которая часто изменяется. ORM-кэш привязывается ко всей таблице EventTable, а не к конкретной записи. Изменение любой записи в таблице приводит к сбросу кэша всех записей. Поэтому кэш постоянно очищается и не используется.

Решением будет убрать ORM-кэширование и заменить его на обычный кэш
EOT;

                $q18Rules = <<<'EOT'
В ответе должно быть указано:
1) Что ORM-кэширование сбрасывается весь кэш для таблицы при любом изменении и это является основной причиной, почему hit ratio маленький.
2) Что решением будет убрать ORM-кэширование и заменить его на обычное (так же допустим ManageCache или TaggedCache или аналоги их написаний)
В качестве решения допускается написать готовый код с реализацией обычного кэширования, но не является обязательным.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q18Text) . "',
                        'FREE',
                        1800,
                        '" . $DB->ForSql($q18Ref) . "',
                        '" . $DB->ForSql($q18Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 19: ORM-запрос с JOIN
                // ========================================================
                $q19Text = <<<'EOT'
**Разработчик написал ORM-запрос:**

```
$deals = \Bitrix\SomeModule\SomeTable::query()
    ->setSelect(['ID', 'TITLE', 'COMPANY_NAME' => 'COMPANY_BY.TITLE', 'DATE_CREATE'])
    ->setFilter(['ID' => '6'])
    ->setCacheTtl(60)
    ->fetchAll();
```

Оцените, является ли этот код оптимальным с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант
EOT;

                $q19Ref = <<<'EOT'
Данный запрос не является оптимальным по двум причинам:
1) Слишком маленький TTL для кэширования
2) В запросе используется JOIN, поэтому кэширование работать не будет.

Нужно добавить 'cache_joins' => true и поменять TTL хотя бы на 1 час или больше.
Итоговый запрос:
$deals = \Bitrix\SomeModule\SomeTable::query()
    ->setSelect(['ID', 'TITLE', 'COMPANY_NAME' => 'COMPANY_BY.TITLE', 'DATE_CREATE'])
    ->setFilter(['ID' => '6'])
    ->setCacheTtl(3600)
    ->cacheJoins(true)
    ->fetchAll();
EOT;

                $q19Rules = <<<'EOT'
В ответе должны фигурировать 2 пункта (порядок не важен):
1) Слишком маленький TTL для ORM-кэширования
2) Отсутствует cacheJoins
Так же, в ответе обязательно должно быть исправленный пример, похожий на пример из эталонного ответа. Допускается TTL равное часу или больше, но не меньше.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q19Text) . "',
                        'FREE',
                        1900,
                        '" . $DB->ForSql($q19Ref) . "',
                        '" . $DB->ForSql($q19Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 20: Вложенные тэги кэша
                // ========================================================
                $q20Text = <<<'EOT'
**Оцените корректность кода**

Разработчик написал код, который кэширует информацию о пользователе, а так же отдельно его статистику (время входа и прочие метаданные)
Оцените, является ли этот код оптимальным с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант

```
class UserDataManager
{
    private function getUserAuthHistory($userId)
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $cache = Cache::createInstance();

        $cacheId = "stats_user_{$userId}";
        $cacheDir = "/users/stats/";

        $taggedCache->startTagCache($cacheDir);

        if ($cache->initCache(600, $cacheId, $cacheDir))
				{
            $data = $cache->getVars();
            $taggedCache->endTagCache();
            return $data;
        }

        $cache->startDataCache();

        $taggedCache->registerTag("user_stats_{$userId}");
        $taggedCache->registerTag("stats_all");

        $data = [
            'user_id' => $userId,
            'visits' => rand(10, 100),
            'actions' => rand(5, 50)
        ];

        $cache->endDataCache($data);
        $taggedCache->endTagCache();

        return $data;
    }

    public function getUserProfile($userId)
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $cache = Cache::createInstance();

        $cacheId = "profile_{$userId}";
        $cacheDir = "/users/profile/";

        // Основной блок тегирования
        $taggedCache->startTagCache($cacheDir);

        if ($cache->initCache(3600, $cacheId, $cacheDir))
				{
            return $cache->getVars();
        }

        $cache->startDataCache();

        $taggedCache->registerTag("user_{$userId}");
        $taggedCache->registerTag("profiles_all");

        $stats = $this->getUserAuthHistory($userId);

        $result = [
            'user' => [
                'id' => $userId,
                'name' => "User{$userId}",
                'email' => "user{$userId}@example.com"
            ],
            'stats' => $stats
        ];

        $cache->endDataCache($result);
        $taggedCache->endTagCache();

        return $result;
    }
}

$manager = new UserDataManager();
$profile = $manager->getUserProfile(42);
```
EOT;

                $q20Ref = <<<'EOT'
Здесь 2 проблемы:
1) Теги из приватного метода будут привязаны к тэгам внешнего метода, чего быть не должно. В итоге, очистка тэга (например, clearByTag("user_stats_42")) сбросит не только статистику, но и весь профиль пользователя, что некорректно.
2) Директория тэгированного кэша в обоих случаях не шардирована, что так же повличет некорректную очистку кэша.

Соответственно, нужно выполнять приватный метод либо до либо после начала и конца кэширования в основном методе, а так же сделать шардирование директорий кэша для каждого метода класса.

Корректный код:

```
use Bitrix\Main\Application;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\Data\TaggedCache;

class UserDataManager
{
    private function getUserAuthHistory($userId)
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $cache = Cache::createInstance();

        $cacheId = "stats_user_{$userId}";
        $cacheDir = "/users/stats/" . substr(md5($cacheId ), 2, 2) . '/' . $cacheId . '/';

        $taggedCache->startTagCache($cacheDir);

        if ($cache->initCache(600, $cacheId, $cacheDir))
				{
            $data = $cache->getVars();
            $taggedCache->endTagCache();
            return $data;
        }

        $cache->startDataCache();

        $taggedCache->registerTag("user_stats_{$userId}");
        $taggedCache->registerTag("stats_all");

        $data = [
            'user_id' => $userId,
            'visits' => rand(10, 100),
            'actions' => rand(5, 50)
        ];

        $cache->endDataCache($data);
        $taggedCache->endTagCache();

        return $data;
    }

    // Основной метод: получение данных пользователя
    public function getUserProfile($userId)
    {
        $taggedCache = Application::getInstance()->getTaggedCache();
        $cache = Cache::createInstance();

        $cacheId = "profile_{$userId}";
        $cacheDir = "/users/profile/" . substr(md5($cacheId ), 2, 2) . '/' . $cacheId . '/';

		$stats = $this->getUserAuthHistory($userId);

        // Основной блок тегирования
        $taggedCache->startTagCache($cacheDir);

        if ($cache->initCache(3600, $cacheId, $cacheDir)) {
            return $cache->getVars();
        }

        $cache->startDataCache();

        // Основные теги профиля
        $taggedCache->registerTag("user_{$userId}");
        $taggedCache->registerTag("profiles_all");

        $result = [
            'user' => [
                'id' => $userId,
                'name' => "User{$userId}",
                'email' => "user{$userId}@example.com"
            ],
            'stats' => $stats
        ];

        $cache->endDataCache($result);
        $taggedCache->endTagCache();

        return $result;
    }
}

$manager = new UserDataManager();
$profile = $manager->getUserProfile(44);
```
EOT;

                $q20Rules = <<<'EOT'
В ответе должно быть сказано(последовательность не важна):
1) Что тэги в приватном методе (внутреннем, вложенном) свяжутся с тэгами основного метода, что повлечет некорректную инвалидацию по тэгам.
2) Директории кэша не шардированы, что так же повлетечет некорректную инвалидацию по тэгам
Так же обязательно должен быть корректный пример кода. Он может немного отличаться от эталонного в ответе. Главное, чтобы было видно, что директория кэша в обоих методах шардирована и что внутренний метод запускается ДО или ПОСЛЕ кэширования в основном методе, чтобы тэги не поднялись вверх.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q20Text) . "',
                        'FREE',
                        2000,
                        '" . $DB->ForSql($q20Ref) . "',
                        '" . $DB->ForSql($q20Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 21: Блокирующий режим кэша
                // ========================================================
                $q21Text = <<<'EOT'
**Оцените корректность кода**

Разработчик написал код кэширования тяжёлого запроса на главной странице сайта, на которую поступает основная нагрузка:

```
$cache = Cache::createInstance();

if ($cache->initCache(3600, 'heavy_query', '/my_cache/'))
{
    $data = $cache->getVars();
}
else
{
    $cache->startDataCache();
    $data = $this->executeHeavyQuery(); // Выполняется около 5-ти секунд
    $cache->endDataCache($data);
}
```

На сайте, в среднем 10000 RPS. Код работает корректно — при каждом хите кэш успешно читается или создаётся.

Есть ли проблемы у данного решения с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант
EOT;

                $q21Ref = <<<'EOT'
Решение не совсем оптимально, так как когда TTL истекает, все параллельные запросы одновременно получают Cache Miss и начинают выполнять тяжёлый запрос. В течение 5 секунд (пока первый запрос не завершится) все запросы обращаются к БД, запрашивая одни и те же данные.

Решение — блокирующий режим ('actual_data' => false):
$cache = Cache::createInstance([
    'actual_data' => false
]);

if ($cache->initCache(3600, 'heavy_query', '/my_cache/'))
{
    $data = $cache->getVars();
}
else
{
    $cache->startDataCache();
    $data = $this->executeHeavyQuery();
    $cache->endDataCache($data);
}
EOT;

                $q21Rules = <<<'EOT'
В ответе должно присутствовать:
1) Понимание, что при истечении TTL может произойти большое количество одновременных запросов к БД, что негативно скажется на производительности.
2) Решение через 'actual_data' => false
Так же должен присутствовать исправленный код, можно в сокращенном варианте, главное, чтобы была передана суть блокирующего режима через 'actual_data' => false
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q21Text) . "',
                        'FREE',
                        2100,
                        '" . $DB->ForSql($q21Ref) . "',
                        '" . $DB->ForSql($q21Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 22: Избыточное кэширование
                // ========================================================
                $q22Text = <<<'EOT'
**Почему нужно кэшировать только необходимые данные?**

На сайте развёрнут Redis. Разработчик решил "оптимизировать" сайт и добавил кэширование абсолютно везде: к каждому SQL-запросу, к каждому методу, к каждому массиву данных.
**Вопрос:** Почему это может быть вредно для производительности?
Чтобы ответ засчитался как 'Верный' необходимо указать минимум 3 ВЕРНЫЕ причины.
EOT;

                $q22Ref = <<<'EOT'
1) Overhead на сериализацию/десериализацию: Каждая запись и чтение кэша требует serialize() и unserialize(). Если записывать кэш для абсолютно всех данных, то есть вероятность, что часть кэшированных данных никогда не будут запрошены, однако мы тратим ресурсы на кэширование этих данных.

2) Увеличение объёма хранилища и вытеснение полезных ключей: Бесполезный кэш быстро заполняют память, вызывая Evictions (вытеснение) полезных данных.

3) Сложность инвалидации: Чем больше кэшей, тем сложнее правильно их сбрасывать. Это приводит к устаревшим данным или избыточным сбросам.

4) Сетевые задержки: Каждое обращение к Redis — это сетевой запрос. Не каждая операция должна кэшироваться, так как данные могут быть получены быстрее, чем из кэша, например, простые вычисления.

5) Усложнение отладки: При проблемах сложно понять, какой из сотен кэшей устарел или не сбросился
EOT;

                $q22Rules = <<<'EOT'
Пользователь может указать сколько угодно причин, но среди них должно быть 3 ВЕРНЫЕ.
Они должны быть из списка. Допускается их объединение или перефразирование. Допускается, если в ответе будет 1-на причина, которая внутри содержит несколько, тогда нужно считать каждую отдельно, а не как одну.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q22Text) . "',
                        'FREE',
                        2200,
                        '" . $DB->ForSql($q22Ref) . "',
                        '" . $DB->ForSql($q22Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 23: CACHE_GROUPS в компоненте
                // ========================================================
                $q23Text = <<<'EOT'
**Кэширование компонента**

На сайте есть раздел для сотрудников. После авторизации пользователь видит контент, предназначенный для другого отдела.
Вопрос: Какие причины могут вызвать эту проблему и как её решить?

```
// Пример кэширования компонента при вызове
$APPLICATION->IncludeComponent(
    'bitrix:some.list',
    'my_template',
    [
        // Параметры компонента
        'TYPE' => 'info',
        'ID' => $ID,
        'SORT_BY1' => 'ACTIVE_FROM',
        'SORT_ORDER1' => 'DESC',
        'CACHE_TYPE' => 'A',
        'CACHE_TIME' => 3600, // Время жизни кэша в секундах (1 час)
        'CACHE_GROUPS' => 'N',
        'CACHE_ADDITIONAL_KEY' => 'my_custom_key_' . $ID,
    ],
    false
);
```
EOT;

                $q23Ref = <<<'EOT'
В кэшировании компонента указано 'CACHE_GROUPS' => 'N', т.е. данные кэшируются независимо от группы и прав пользователей и показываются абсолютно всем из одного кэша. Это и служит причиной.

Нужно заменить 'CACHE_GROUPS' => 'N' на 'CACHE_GROUPS' => 'Y'
EOT;

                $q23Rules = <<<'EOT'
В ответе должно фигурировать, что наиболее вероятная причина в 'CACHE_GROUPS' => 'N', который кэширует данные для всех, не разделяя на права и группы.
В ответе можно указать как исправленный код целиком, так и просто указать, что нужно поменять 'CACHE_GROUPS' => 'N' на 'CACHE_GROUPS' => 'Y'
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q23Text) . "',
                        'FREE',
                        2300,
                        '" . $DB->ForSql($q23Ref) . "',
                        '" . $DB->ForSql($q23Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 24: Агент без проверки кэша
                // ========================================================
                $q24Text = <<<'EOT'
**Оцените корректность кода агента**

Разработчик добавил агента, который каждые 2 часа собирает статистику, сохраняет её в кэш и отправляет на endpoint.
Известно, что в случае обновления статистики, кэш инвалидируется силами системы, задача агента только получить данные и передать их.

Регистрация агента:
```
\CAgent::AddAgent(
	'\\Bitrix\\MyModule\\Agent::run();',
	'my_module',
	'N',
	7200
);
```

Сам агент:
```
function MyStatAgent()
{
    $cache = Cache::createInstance();
    $cache->startDataCache(3600, 'my_stats', '/stats/');

    $stats = collectHeavyStats();

    $cache->endDataCache($stats);

    // остальная логика
}
```
Оцените, является ли этот код оптимальным с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант
EOT;

                $q24Ref = <<<'EOT'
Проблемы:
1) Агент всегда пересчитывает статистику, даже если кэш актуален. Метод startDataCache() здесь вызывается без проверки — он перезаписывает кэш при каждом запуске агента, независимо от того, истёк ли TTL.
2) TTL кэша слишком маленький, когда агент вновь запускается, кэш уже истекает. Нужно сделать TTL больше.

Корректный код:
function MyStatAgent()
{
    $cache = Cache::createInstance();

    // Сначала проверяем, нужен ли пересчёт
    if ($cache->initCache(86400, 'my_stats', '/stats/'))
    {
        return 'MyStatAgent();';
    }

    $cache->startDataCache();
    $stats = collectHeavyStats();
    $cache->endDataCache($stats);

    return 'MyStatAgent();';
}
EOT;

                $q24Rules = <<<'EOT'
В ответе должно быть указано (порядок не важен):
1) Что агент только записывает кэш, но не пытается его прочесть и получить из него данные.
2) TTL кэша слишком маленький
Так же в ответе обязательно должен быть исправленный вариант. Допустимо в сокращенном варианте, передающем суть. TTL кэша может отличаться от эталонного ответа, но должен быть не меньше, чем период запуска агента (3600).
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q24Text) . "',
                        'FREE',
                        2400,
                        '" . $DB->ForSql($q24Ref) . "',
                        '" . $DB->ForSql($q24Rules) . "',
                        1
                    )
                ");

                // ========================================================
                // Вопрос 25: Кэширование несуществующих данных
                // ========================================================
                $q25Text = <<<'EOT'
**Оптимален ли код?**

На главной странице магазина для пользователей реализован фильтр, в котором можно искать данные по ID элемента.
На сайте большой трафик. Разработчик написал код для кэширования результатов.

```
public static function getElementData($elementId)
{
    if (!isset(self::$cache[$elementId]))
		{
        $data = self::queryDatabase($elementId);

        if ($data !== null)
				{
            self::$cache[$elementId] = $data;
        }
    }

    return self::$cache[$elementId] ?? null;
}
```

Оцените, является ли этот код оптимальным с точки зрения производительности. Кратко обоснуйте свое мнение.
Если код не оптимален, напишите оптимальный вариант
EOT;

                $q25Ref = <<<'EOT'
Проблема кода заключается в том, что мы не кэшируем варианты, когда результат отсутствует.
Это может привести к тому, что пользователи будут делать запрос по несуществующей записи и каждый раз делать запросы к БД, вызывая повышенную нагрузку или DDOS-атаку.
В данном случае оптимально будет кэшировать так же варианты, когда значения нет.

public static function getElementData($elementId)
{
    // ...код
    if (!isset(self::$cache[$elementId]))
        {
            $data = self::queryDatabase($elementId);
             self::$cache[$elementId] = $data ?: false;

        }

    return self::$cache[$elementId] ?: null;
}
EOT;

                $q25Rules = <<<'EOT'
В ответе нужно указать (одно из двух или всё сразу): что мы не кэшируем ситуации, когда записи в БД нет, что может вызвать ситуации, когда пользователи вводят запросы по значениям, которые не кэшируются и создают нагрузку либо злоумышленники могут делать DDOS-атаки.
Так же нужно написать исправленный пример полностью или частично, передав главную суть, что мы кэшируем ситуации, когда в БД нет данных.
EOT;

                $DB->Query("
                    INSERT INTO smart_perf_testing_question (TEST_ID, TEXT, TYPE, SORT, REFERENCE_ANSWER, VALIDATION_RULES, POINTS)
                    VALUES (
                        {$testId},
                        '" . $DB->ForSql($q25Text) . "',
                        'FREE',
                        2500,
                        '" . $DB->ForSql($q25Ref) . "',
                        '" . $DB->ForSql($q25Rules) . "',
                        1
                    )
                ");
            }
        }
    }

    setSmartPerfTestingUpdaterVersion(5);
}
