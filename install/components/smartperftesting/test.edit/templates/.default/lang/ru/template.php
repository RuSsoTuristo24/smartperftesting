<?php
$MESS['SMART_PERF_TESTING_TEST_EDIT_TITLE_EDIT'] = 'Редактирование теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_TITLE_CREATE'] = 'Создание теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BACK_TO_LIST'] = 'Назад к списку тестов';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_NAME'] = 'Название теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_DESCRIPTION'] = 'Описание';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_DESCRIPTION_HINT'] = 'Краткое описание теста, которое увидят пользователи.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_PASSING_SCORE'] = 'Проходной балл (%)';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_DURATION'] = 'Длительность теста (минут)';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOWED_INCORRECT_ATTEMPTS'] = 'Количество возможных неправильных ответов (AI)';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOWED_INCORRECT_ATTEMPTS_HINT'] = 'Количество попыток ответить неверно на вопрос с AI, прежде чем он будет засчитан как неверный. 0 - сразу переходить к следующему вопросу при неверном ответе.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_UNLIMITED_FREE_ATTEMPTS'] = 'Безлимитные попытки для вопросов типа FREE';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_UNLIMITED_FREE_ATTEMPTS_HINT'] = 'Если включено, количество попыток для вопросов типа FREE не ограничено (счётчик покажет «Попыток: без ограничений»).';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_MAX_ATTEMPTS'] = 'Максимальное количество попыток прохождения теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_MAX_ATTEMPTS_HINT'] = 'Количество попыток, которое пользователь может предпринять для прохождения всего теста. 0 - неограниченное количество попыток. После исчерпания попыток кнопка "Начать тест" станет неактивной.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOW_OVERDUE_WITH_PENALTY'] = 'Разрешить продолжать тест после окончания времени с штрафом';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOW_OVERDUE_WITH_PENALTY_HINT'] = 'После истечения времени тест можно продолжать: -1 балл за сам факт просрочки и ещё -1 балл за каждые полные 10 минут после таймера.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_APPLY_ATTEMPTS_TO_ALL_TYPES'] = 'Применять попытки ко всем типам вопросов (SINGLE, MULTI, FREE)';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_SHOW_AI_COMMENTS'] = 'Выводить комментарии AI при проверке';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_SHOW_AI_COMMENTS_IN_RESULTS'] = 'Выводить комментарии AI в результатах теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_SHOW_USER_ANSWERS'] = 'Показывать ответы пользователя в результатах';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_SAVE_ADMIN_AI_COMMENT'] = 'Сохранять детальные комментарии AI для администратора (для отладки)';

// Случайные вопросы
$MESS['SMART_PERF_TESTING_TEST_EDIT_RANDOM_QUESTIONS_SECTION'] = 'Случайные вопросы';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT'] = 'Количество вопросов для показа';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT_HINT'] = '0 = показывать все вопросы. Если больше 0, из всех вопросов теста будет выбрано указанное количество. Обязательные вопросы всегда включаются, остальные места заполняются из необязательных.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS'] = 'Случайный порядок вопросов';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS_HINT'] = 'Если включено, порядок вопросов будет случайным для каждого пользователя. При продолжении теста порядок сохраняется.';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS'] = 'Случайный порядок вариантов ответа';
$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS_HINT'] = 'Если включено, порядок вариантов ответа будет случайным при каждом показе вопроса.';

$MESS['SMART_PERF_TESTING_TEST_EDIT_FIELD_ACTIVE'] = 'Активен (доступен для прохождения)';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BTN_SAVE'] = 'Сохранить';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BTN_EDIT_QUESTIONS'] = 'Редактировать вопросы';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BTN_MANAGE_QUOTA'] = 'Управление квотами';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BTN_DELETE'] = 'Удалить тест';
$MESS['SMART_PERF_TESTING_TEST_EDIT_BTN_CANCEL'] = 'Отмена';
$MESS['SMART_PERF_TESTING_TEST_EDIT_DELETE_CONFIRM'] = 'Вы уверены, что хотите удалить этот тест? Все связанные данные (вопросы, попытки, квоты) будут безвозвратно удалены!';
$MESS['SMART_PERF_TESTING_TEST_EDIT_DELETE_SUCCESS'] = 'Тест успешно удален';
$MESS['SMART_PERF_TESTING_TEST_EDIT_DELETE_ERROR'] = 'Ошибка при удалении теста';
$MESS['SMART_PERF_TESTING_TEST_EDIT_JS_SAVED'] = 'Тест сохранён!';
$MESS['SMART_PERF_TESTING_TEST_EDIT_JS_SAVE_ERROR_DEFAULT'] = 'Ошибка сохранения теста';
