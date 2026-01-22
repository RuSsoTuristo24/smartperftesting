<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Type\DateTime;
use SmartPerfTesting\Internal\Access\AccessChecker;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\ExternalUserTable;
use SmartPerfTesting\Internal\Model\UserAnswerTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Model\QuestionStatusTable;

class ReportService
{
    public function checkAdminPermissions(): bool
    {
        return AccessChecker::isAdmin();
    }

    private function getStatusText(string $status): string
    {
        $statuses = [
            'IN_PROGRESS' => Loc::getMessage('SMART_PERF_TESTING_STATUS_IN_PROGRESS'),
            'CHECKING_AI' => Loc::getMessage('SMART_PERF_TESTING_STATUS_CHECKING_AI'),
            'COMPLETED' => Loc::getMessage('SMART_PERF_TESTING_STATUS_COMPLETED'),
            'FAILED' => Loc::getMessage('SMART_PERF_TESTING_STATUS_FAILED')
        ];
        return $statuses[$status] ?? $status;
    }

    private function shortenQuestionText(string $text): string
    {
        if (empty($text)) {
            return '';
        }
        $text = preg_replace('/^#+\s*/', '', $text);
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $firstLine = trim($lines[0]);
        if (mb_strlen($firstLine) > 150) {
            $firstLine = mb_substr($firstLine, 0, 147) . '...';
        }
        return $firstLine;
    }

    /**
     * Форматирует длительность в секундах в читаемый формат.
     *
     * @param int $seconds Длительность в секундах
     *
     * @return string Отформатированная строка (например, "15 мин 30 сек" или "1 ч 20 мин")
     */
    private function formatDuration(int $seconds): string
    {
        if ($seconds < 0)
        {
            return '-';
        }

        if ($seconds === 0)
        {
            return '0 ' . Loc::getMessage('SMART_PERF_TESTING_REPORT_DURATION_SECONDS_SHORT');
        }

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        $parts = [];
        
        if ($hours > 0)
        {
            $parts[] = $hours . ' ' . Loc::getMessage('SMART_PERF_TESTING_REPORT_DURATION_HOURS_SHORT');
        }
        
        if ($minutes > 0 || $hours > 0)
        {
            $parts[] = $minutes . ' ' . Loc::getMessage('SMART_PERF_TESTING_REPORT_DURATION_MINUTES_SHORT');
        }
        
        if ($hours === 0)
        {
            $parts[] = $secs . ' ' . Loc::getMessage('SMART_PERF_TESTING_REPORT_DURATION_SECONDS_SHORT');
        }

        return implode(' ', $parts);
    }

    /**
     * Получает данные отчетов по тестированию.
     * Проверка прав выполняется внутри метода.
     *
     * @param array $requestData Данные запроса (параметры фильтрации)
     *
     * @return Result Содержит массив с ключами: TESTS, ATTEMPTS, FILTER
     */
    public function getReportsData(array $requestData): Result
    {
        $result = new Result();
        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $currentExternalUserId = AccessChecker::getExternalUserId();
        $isAdmin = $this->checkAdminPermissions();

        if (!$isAdmin && $currentExternalUserId <= 0)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: authentication required';
            }

            return $result->addError(new Error($errorMessage));
        }

        // Получаем список тестов для фильтра
        $tests = [];
        $testsDb = TestTable::getList([
            'select' => ['ID', 'NAME'],
            'order' => ['NAME' => 'ASC']
        ]);
        while ($test = $testsDb->fetch()) {
            $tests[] = $test;
        }

        // Формируем фильтр
        $filter = [];
        if ($isAdmin)
        {
            if (!empty($requestData['test_id']))
            {
                $filter['TEST_ID'] = (int)$requestData['test_id'];
            }
            if (!empty($requestData['status']))
            {
                $filter['STATUS'] = $requestData['status'];
            }
            if (!empty($requestData['external_user_id']))
            {
                $filter['EXTERNAL_USER.EXTERNAL_ID'] = (int)$requestData['external_user_id'];
            }
            if (!empty($requestData['external_user_last_name']))
            {
                $filter['%EXTERNAL_USER.LAST_NAME'] = $requestData['external_user_last_name'] . '%';
            }
            if (!empty($requestData['external_user_name']))
            {
                $filter['%EXTERNAL_USER.NAME'] = $requestData['external_user_name'] . '%';
            }
            if (!empty($requestData['external_user_email']))
            {
                $filter['%EXTERNAL_USER.EMAIL'] = $requestData['external_user_email'] . '%';
            }
        }
        else
        {
            // Для не-админов фильтруем только по их externalId
            // Используем JOIN с EXTERNAL_USER.EXTERNAL_ID для правильной идентификации
            $filter['EXTERNAL_USER.EXTERNAL_ID'] = $currentExternalUserId;
            if (!empty($requestData['test_id']))
            {
                $filter['TEST_ID'] = (int)$requestData['test_id'];
            }
        }
        
        if (!empty($requestData['date_from']))
        {
            $filter['>=DATE_START'] = new DateTime($requestData['date_from'], 'Y-m-d');
        }
        if (!empty($requestData['date_to']))
        {
            $filter['<=DATE_START'] = new DateTime($requestData['date_to'] . ' 23:59:59', 'Y-m-d H:i:s');
        }

        // Получаем попытки
        $attempts = [];
        $query = AttemptTable::query();

        $query->addSelect('ID')
              ->addSelect('TEST_ID')
              ->addSelect('USER_ID')
              ->addSelect('EXTERNAL_USER_ID')
              ->addSelect('IP_ADDRESS')
              ->addSelect('DATE_START')
              ->addSelect('DATE_FINISH')
              ->addSelect('STATUS')
              ->addSelect('SCORE')
              ->addSelect('MAX_SCORE')
              ->addSelect('TEST.NAME', 'TEST_NAME')
              ->addSelect('EXTERNAL_USER.NAME', 'EXTERNAL_USER_NAME')
              ->addSelect('EXTERNAL_USER.LAST_NAME', 'EXTERNAL_USER_LAST_NAME')
              ->addSelect('EXTERNAL_USER.EMAIL', 'EXTERNAL_USER_EMAIL')
              ->addSelect('EXTERNAL_USER.EXTERNAL_ID', 'EXTERNAL_USER_EXTERNAL_ID');

        foreach ($filter as $key => $value)
        {
            if (strpos($key, '%') === 0)
            {
                $query->whereLike(substr($key, 1), $value);
            }
            elseif (strpos($key, '>=') === 0)
            {
                $query->where(substr($key, 2), '>=', $value);
            }
            elseif (strpos($key, '<=') === 0)
            {
                $query->where(substr($key, 2), '<=', $value);
            }
            else
            {
                $query->where($key, $value);
            }
        }

        $query->addOrder('DATE_START', 'DESC')
              ->setLimit(1000);

        $attemptsDb = $query->exec();

        while ($attempt = $attemptsDb->fetch()) {
            // Если для админа не удалось получить данные пользователя через EXTERNAL_ID (возможно, старая запись с ID)
            if ($isAdmin && (empty($attempt['EXTERNAL_USER_NAME']) || empty($attempt['EXTERNAL_USER_EMAIL'])))
            {
                $externalUser = ExternalUserTable::getList([
                    'filter' => ['ID' => $attempt['EXTERNAL_USER_ID']],
                    'select' => ['NAME', 'LAST_NAME', 'EMAIL', 'EXTERNAL_ID']
                ])->fetch();
                if ($externalUser)
                {
                    $attempt['EXTERNAL_USER_NAME'] = $externalUser['NAME'];
                    $attempt['EXTERNAL_USER_LAST_NAME'] = $externalUser['LAST_NAME'];
                    $attempt['EXTERNAL_USER_EMAIL'] = $externalUser['EMAIL'];
                    $attempt['EXTERNAL_USER_EXTERNAL_ID'] = $externalUser['EXTERNAL_ID'];
                }
            }

            if ($attempt['MAX_SCORE'] > 0)
            {
                $attempt['PERCENT'] = round(($attempt['SCORE'] / $attempt['MAX_SCORE']) * 100);
            }
            else
            {
                $attempt['PERCENT'] = 0;
            }
            if ($attempt['DATE_START'])
            {
                $attempt['DATE_START_FORMATTED'] = $attempt['DATE_START']->format('d.m.Y H:i');
            }
            if ($attempt['DATE_FINISH'])
            {
                $attempt['DATE_FINISH_FORMATTED'] = $attempt['DATE_FINISH']->format('d.m.Y H:i');
            }
            
            // Вычисление длительности прохождения теста
            if ($attempt['DATE_START'] && $attempt['DATE_FINISH'])
            {
                $durationSeconds = $attempt['DATE_FINISH']->getTimestamp() - $attempt['DATE_START']->getTimestamp();
                $attempt['DURATION_FORMATTED'] = $this->formatDuration($durationSeconds);
                $attempt['DURATION_SECONDS'] = $durationSeconds;
            }
            else
            {
                $attempt['DURATION_FORMATTED'] = '-';
                $attempt['DURATION_SECONDS'] = 0;
            }
            
            $attempts[] = $attempt;
        }

        return $result->setData([
            'TESTS' => $tests,
            'ATTEMPTS' => $attempts,
            'FILTER' => $requestData
        ]);
    }

    /**
     * Экспортирует результаты тестирования в Excel (CSV).
     * Проверка прав выполняется внутри метода.
     *
     * @param array $filterData Данные фильтрации
     *
     * @return Result Содержит массив с ключами: filename, content
     */
    public function exportExcel(array $filterData): Result
    {
        $result = new Result();
        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $currentExternalUserId = AccessChecker::getExternalUserId();
        $isAdmin = $this->checkAdminPermissions();

        if (!$isAdmin && $currentExternalUserId <= 0)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: authentication required';
            }

            return $result->addError(new Error($errorMessage));
        }

        $dbFilter = [];
        if ($isAdmin)
        {
            if (!empty($filterData['test_id']))
            {
                $dbFilter['TEST_ID'] = (int)$filterData['test_id'];
            }
            if (!empty($filterData['status']))
            {
                $dbFilter['STATUS'] = $filterData['status'];
            }
            if (!empty($filterData['external_user_id'])) {
                $dbFilter['EXTERNAL_USER.EXTERNAL_ID'] = (int)$filterData['external_user_id'];
            }
            if (!empty($filterData['external_user_last_name'])) {
                $dbFilter['%EXTERNAL_USER.LAST_NAME'] = '%' . $filterData['external_user_last_name'] . '%';
            }
            if (!empty($filterData['external_user_name'])) {
                $dbFilter['%EXTERNAL_USER.NAME'] = '%' . $filterData['external_user_name'] . '%';
            }
            if (!empty($filterData['external_user_email'])) {
                $dbFilter['%EXTERNAL_USER.EMAIL'] = '%' . $filterData['external_user_email'] . '%';
            }
        } else {
            // Для не-админов фильтруем только по их externalId
            // Используем JOIN с EXTERNAL_USER.EXTERNAL_ID для правильной идентификации
            $dbFilter['EXTERNAL_USER.EXTERNAL_ID'] = $currentExternalUserId;
            if (!empty($filterData['test_id'])) {
                $dbFilter['TEST_ID'] = (int)$filterData['test_id'];
            }
        }

        $query = AttemptTable::query();
        $query->addSelect('ID')
              ->addSelect('DATE_START')
              ->addSelect('DATE_FINISH')
              ->addSelect('STATUS')
              ->addSelect('SCORE')
              ->addSelect('MAX_SCORE')
              ->addSelect('TEST.NAME', 'TEST_NAME')
              ->addSelect('EXTERNAL_USER.NAME', 'EXTERNAL_USER_NAME')
              ->addSelect('EXTERNAL_USER.LAST_NAME', 'EXTERNAL_USER_LAST_NAME')
              ->addSelect('EXTERNAL_USER.EMAIL', 'EXTERNAL_USER_EMAIL')
              ->addSelect('EXTERNAL_USER.EXTERNAL_ID', 'EXTERNAL_USER_EXTERNAL_ID');
        
        foreach ($dbFilter as $key => $value)
        {
            if (strpos($key, '%') === 0)
            {
                $query->whereLike(substr($key, 1), $value);
            }
            else
            {
                $query->where($key, $value);
            }
        }

        $query->addOrder('DATE_START', 'DESC');
        $attemptsDb = $query->exec();
        
        $csv = [];
        $csv[] = ['ID', Loc::getMessage('SMART_PERF_TESTING_REPORT_TEST_NAME'), Loc::getMessage('SMART_PERF_TESTING_REPORT_USER'), Loc::getMessage('SMART_PERF_TESTING_REPORT_EMAIL'), Loc::getMessage('SMART_PERF_TESTING_REPORT_IP_ADDRESS'), Loc::getMessage('SMART_PERF_TESTING_REPORT_DATE_START'), Loc::getMessage('SMART_PERF_TESTING_REPORT_DATE_FINISH'), Loc::getMessage('SMART_PERF_TESTING_REPORT_STATUS'), Loc::getMessage('SMART_PERF_TESTING_REPORT_SCORE'), Loc::getMessage('SMART_PERF_TESTING_REPORT_PERCENT')];
        
        while ($attempt = $attemptsDb->fetch()) {
            // Если для админа не удалось получить данные пользователя через EXTERNAL_ID (возможно, старая запись с ID)
            if ($isAdmin && (empty($attempt['EXTERNAL_USER_NAME']) || empty($attempt['EXTERNAL_USER_EMAIL'])))
            {
                $externalUser = ExternalUserTable::getList([
                    'filter' => ['ID' => $attempt['EXTERNAL_USER_ID']],
                    'select' => ['NAME', 'LAST_NAME', 'EMAIL', 'EXTERNAL_ID']
                ])->fetch();
                if ($externalUser)
                {
                    $attempt['EXTERNAL_USER_NAME'] = $externalUser['NAME'];
                    $attempt['EXTERNAL_USER_LAST_NAME'] = $externalUser['LAST_NAME'];
                    $attempt['EXTERNAL_USER_EMAIL'] = $externalUser['EMAIL'];
                    $attempt['EXTERNAL_USER_EXTERNAL_ID'] = $externalUser['EXTERNAL_ID'];
                }
            }
            
            $percent = ($attempt['MAX_SCORE'] > 0) ? round(($attempt['SCORE'] / $attempt['MAX_SCORE']) * 100) : 0;
            
            $csv[] = [
                $attempt['ID'],
                $attempt['TEST_NAME'],
                $attempt['EXTERNAL_USER_LAST_NAME'] . ' ' . $attempt['EXTERNAL_USER_NAME'],
                $attempt['EXTERNAL_USER_EMAIL'],
                $attempt['IP_ADDRESS'] ?? '-',
                $attempt['DATE_START'] ? $attempt['DATE_START']->format('d.m.Y H:i') : '',
                $attempt['DATE_FINISH'] ? $attempt['DATE_FINISH']->format('d.m.Y H:i') : '',
                $this->getStatusText($attempt['STATUS']),
                $attempt['SCORE'] . ' / ' . $attempt['MAX_SCORE'],
                $percent . '%'
            ];
        }
        
        $output = "\xEF\xBB\xBF"; // UTF-8 BOM
        foreach ($csv as $row)
        {
            $output .= implode(';', array_map(function($cell)
            {
                return '"' . str_replace('"', '""', $cell) . '"';
            }, $row)) . "\n";
        }
        
        $filename = 'test_reports_' . date('Y-m-d_H-i-s') . '.csv';
        
        return $result->setData([
            'filename' => $filename,
            'content' => base64_encode($output)
        ]);
    }

    /**
     * Получает детальные результаты попытки прохождения теста.
     * Проверка прав выполняется внутри метода.
     *
     * @param int $attemptId ID попытки
     *
     * @return Result Содержит массив с ключом 'details'
     */
    public function getAttemptDetails(int $attemptId): Result
    {
        $result = new Result();
        // Используем AccessChecker::getExternalUserId() для восстановления сессии из БД при необходимости
        $currentExternalUserId = AccessChecker::getExternalUserId();
        $isAdmin = $this->checkAdminPermissions();

        if (!$isAdmin && $currentExternalUserId <= 0)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED');
            if (empty($errorMessage))
            {
                $errorMessage = 'Access denied: authentication required';
            }

            return $result->addError(new Error($errorMessage));
        }

        if ($attemptId <= 0)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_REPORT_INVALID_ATTEMPT_ID');
            if (empty($errorMessage))
            {
                $errorMessage = 'Invalid attempt ID';
            }

            return $result->addError(new Error($errorMessage));
        }
        
        // Получаем попытку с данными внешнего пользователя через JOIN
        // Используем новый метод getByIdWithExternalUser для автоматического получения EXTERNAL_ID
        $attempt = AttemptTable::getByIdWithExternalUser($attemptId)->fetch();
            
        if (!$attempt)
        {
            $errorMessage = Loc::getMessage('SMART_PERF_TESTING_REPORT_ATTEMPT_NOT_FOUND');
            if (empty($errorMessage))
            {
                $errorMessage = 'Attempt not found';
            }

            return $result->addError(new Error($errorMessage));
        }

        // Проверка прав доступа для не-администраторов
        // Используем метод getExternalUserId для получения правильного EXTERNAL_ID
        if (!$isAdmin)
        {
            $attemptExternalUserId = AttemptTable::getExternalUserId($attempt);
            
            // Сравниваем EXTERNAL_ID из таблицы с EXTERNAL_ID из сессии
            if ($attemptExternalUserId !== $currentExternalUserId)
            {
                $errorMessage = Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_ATTEMPT_ANOTHER_USER');
                if (empty($errorMessage))
                {
                    $errorMessage = 'Access denied: attempt belongs to another user';
                }

                return $result->addError(new Error($errorMessage));
            }
        }

        $test = TestTable::getById($attempt['TEST_ID'])->fetch();
        
        // Проверяем настройки теста для отображения AI комментариев
        $showAiCommentsInResults = ($test['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'Y') === 'Y';
        $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';

        $answers = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => [
                '*',
                'QUESTION_TEXT' => 'QUESTION.TEXT',
                'QUESTION_TYPE' => 'QUESTION.TYPE',
                'QUESTION_SORT' => 'QUESTION.SORT',
                'AI_COMMENT',
                'ADMIN_AI_COMMENT'
            ],
            'order' => ['QUESTION.SORT' => 'ASC', 'QUESTION_ID' => 'ASC']
        ])->fetchAll();
        
        $results = [];
        foreach ($answers as $answer)
        {
            $userAnswer = '';
            
            if ($answer['QUESTION_TYPE'] === 'FREE')
            {
                $userAnswer = $answer['USER_TEXT'];
            }
            elseif ($answer['QUESTION_TYPE'] === 'SINGLE')
            {
                if ($answer['OPTION_ID'] > 0)
                {
                    $option = OptionTable::getById($answer['OPTION_ID'])->fetch();
                    $userAnswer = $option ? $option['TEXT'] : Loc::getMessage('SMART_PERF_TESTING_REPORT_OPTION_NOT_FOUND');
                }
                else
                {
                    $userAnswer = Loc::getMessage('SMART_PERF_TESTING_REPORT_NOT_SELECTED');
                }
            }
            elseif ($answer['QUESTION_TYPE'] === 'MULTI')
            {
                $selectedOptionIds = json_decode($answer['USER_TEXT'], true); 
                if (!empty($selectedOptionIds) && is_array($selectedOptionIds))
                {
                    $selectedOptionTexts = [];
                    foreach ($selectedOptionIds as $optionId)
                    {
                        $option = OptionTable::getById($optionId)->fetch();
                        if ($option)
                        {
                            $selectedOptionTexts[] = $option['TEXT'];
                        }
                    }
                    $userAnswer = implode(PHP_EOL, $selectedOptionTexts); // Изменяем разделитель на PHP_EOL
                }
                else
                {
                    $userAnswer = Loc::getMessage('SMART_PERF_TESTING_REPORT_NOT_SELECTED');
                }
            }
            
            // Определяем, показывать ли AI комментарии
            $aiComment = '';
            $adminAiComment = '';
            
            // Для не-админов учитываем настройку SHOW_AI_COMMENTS_IN_RESULTS
            if ($isAdmin || $showAiCommentsInResults)
            {
                $aiComment = $answer['AI_COMMENT'] ?? '';
            }
            
            // Формируем базовую структуру результата
            $resultItem = [
                'question_text' => $this->shortenQuestionText($answer['QUESTION_TEXT']),
                'question_type' => $answer['QUESTION_TYPE'],
                'user_answer_text' => $userAnswer,
                'is_correct' => $answer['IS_CORRECT'] === 'Y',
            ];
            
            // ✅ Добавляем ai_comment и show_ai_comments_in_results ТОЛЬКО если опция включена или пользователь админ
            if ($showAiCommentsInResults || $isAdmin) {
                $resultItem['ai_comment'] = $aiComment;
                $resultItem['show_ai_comments_in_results'] = $showAiCommentsInResults;
            }
            
            // ✅ Админский комментарий - добавляем поле ТОЛЬКО для админов и только если включено сохранение
            if ($isAdmin && $saveAdminAiComment)
            {
                $adminAiComment = $answer['ADMIN_AI_COMMENT'] ?? '';
                $resultItem['admin_ai_comment'] = $adminAiComment;
            }
            
            $results[] = $resultItem;
        }
        
        return $result->setData([
            'details' => $results,
        ]);
    }

    /**
     * Удаляет попытки прохождения тестов (только для администраторов).
     *
     * @param array $attemptIds Массив ID попыток для удаления
     *
     * @return Result
     */
    public function deleteAttempts(array $attemptIds): Result
    {
        $result = new Result();

        // Проверка прав администратора
        if (!AccessChecker::isAdmin())
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_REPORT_ACCESS_DENIED')));
        }

        if (empty($attemptIds))
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_REPORT_NO_ATTEMPTS_SELECTED')));
        }

        try
        {
            // Получаем список externalUserId для инвалидации кэша
            $attempts = AttemptTable::getList([
                'filter' => ['@ID' => $attemptIds],
                'select' => ['EXTERNAL_USER_ID']
            ])->fetchAll();
            $externalUserIds = array_unique(array_column($attempts, 'EXTERNAL_USER_ID'));

            // Удаляем связанные данные через ORM

            // 1. Удаляем статусы вопросов
            $questionStatuses = QuestionStatusTable::getList([
                'filter' => ['@ATTEMPT_ID' => $attemptIds],
                'select' => ['ID']
            ])->fetchAll();
            
            foreach ($questionStatuses as $status)
            {
                QuestionStatusTable::delete($status['ID']);
            }

            // 2. Удаляем ответы пользователей
            $userAnswers = UserAnswerTable::getList([
                'filter' => ['@ATTEMPT_ID' => $attemptIds],
                'select' => ['ID']
            ])->fetchAll();
            
            foreach ($userAnswers as $answer)
            {
                UserAnswerTable::delete($answer['ID']);
            }

            // 3. Удаляем сами попытки
            foreach ($attemptIds as $attemptId)
            {
                AttemptTable::delete($attemptId);
            }

            // Инвалидируем кэш статистики для всех затронутых пользователей
            foreach ($externalUserIds as $externalUserId)
            {
                TestListService::invalidateUserStatsCache($externalUserId);
            }

            return $result->setData([
                'deleted_count' => count($attemptIds),
                'message' => Loc::getMessage('SMART_PERF_TESTING_REPORT_ATTEMPTS_DELETED', [
                    '#COUNT#' => count($attemptIds)
                ])
            ]);
        }
        catch (\Exception $e)
        {
            return $result->addError(new Error($e->getMessage()));
        }
    }
}
