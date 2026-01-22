<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Data\Cache;
use SmartPerfTesting\Internal\Model\TestTable;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Service\QuotaService;

Loc::loadMessages(__FILE__);

/**
 * Сервис для получения списка доступных тестов и статистики по ним для пользователя.
 */
class TestListService
{
    /**
     * Кэш-директория для данных о вопросах
     */
    private const CACHE_DIR = '/smartperftesting/questions/';

    /**
     * Кэш-директория для статистики пользователя
     */
    private const USER_STATS_CACHE_DIR = '/smartperftesting/user_stats/';

    /**
     * Время кэша в секундах (1 неделя)
     */
    private const CACHE_TIME = 604800; // 7 дней

    /**
     * Время кэша статистики пользователя (1 час)
     */
    private const USER_STATS_CACHE_TIME = 3600;

    /**
     * Получает количество вопросов для теста с кэшем
     *
     * @param int $testId ID теста
     * @return array Массив с TOTAL_QUESTIONS и QUESTIONS_TO_SHOW, с учетом QUESTIONS_LIMIT
     */
    private function getTestQuestionsCountCached(int $testId): array
    {
        $cacheKey = 'questions_test_' . $testId;
        $cacheDir = '/smartperftesting/questions/' . substr(md5($cacheKey), 2, 2) . '/' . $cacheKey . '/';
        
        $cache = Cache::createInstance();
        if ($cache->initCache(self::CACHE_TIME, $cacheKey, $cacheDir)) 
        {
            return $cache->getVars();
        }

        // Если кэш не найден, получаем из БД
        $cache->startDataCache(self::CACHE_TIME, $cacheKey, $cacheDir);
        
        try 
        {
            // Получаем информацию о тесте
            $dbTest = TestTable::getList([
                'filter' => ['ID' => $testId],
                'select' => ['ID', 'QUESTIONS_LIMIT']
            ])->fetch();
            
            if (!$dbTest) 
            {
                $result = ['TOTAL_QUESTIONS' => 0, 'QUESTIONS_TO_SHOW' => 0];
                $cache->endDataCache($result);
                return $result;
            }
            
            // Подсчитываем общее количество вопросов
            $dbQuestions = QuestionTable::getList([
                'filter' => ['TEST_ID' => $testId],
                'select' => ['ID'],
                'count_total' => true
            ]);
            
            $totalQuestions = $dbQuestions->getCount();
            
            // Определяем, сколько вопросов будет показано
            $questionsLimit = (int)$dbTest['QUESTIONS_LIMIT'];
            if ($questionsLimit > 0 && $questionsLimit < $totalQuestions) 
            {
                $questionsToShow = $questionsLimit;
            } 
            else 
            {
                $questionsToShow = $totalQuestions;
            }
            
            $result = [
                'TOTAL_QUESTIONS' => $totalQuestions,
                'QUESTIONS_TO_SHOW' => $questionsToShow
            ];
            
            $cache->endDataCache($result);
            return $result;
            
        } 
        catch (\Exception $e) 
        {
            $result = ['TOTAL_QUESTIONS' => 0, 'QUESTIONS_TO_SHOW' => 0];
            $cache->abortDataCache();
            return $result;
        }
    }

    /**
     * Инвалидирует кэш для теста
     *
     * @param int $testId ID теста
     * @return void
     */
    public static function invalidateTestQuestionsCache(int $testId): void
    {
        $cacheKey = 'questions_test_' . $testId;
        $cacheDir = '/smartperftesting/questions/' . substr(md5($cacheKey), 2, 2) . '/' . $cacheKey . '/';

        $cache = Cache::createInstance();
        $cache->clean($cacheKey, $cacheDir);
    }

    /**
     * Инвалидирует кэш статистики пользователя
     *
     * @param int $externalUserId ID внешнего пользователя
     * @return void
     */
    public static function invalidateUserStatsCache(int $externalUserId): void
    {
        $cacheKey = 'user_stats_' . $externalUserId;
        $cacheDir = self::USER_STATS_CACHE_DIR . substr(md5($cacheKey), 2, 2) . '/' . $cacheKey . '/';

        $cache = Cache::createInstance();
        $cache->clean($cacheKey, $cacheDir);
    }

    /**
     * Получает статистику попыток пользователя с кэшированием
     *
     * @param int $externalUserId ID внешнего пользователя
     * @param array $testIds Массив ID тестов
     * @return array Массив статистики по тестам
     */
    private function getUserTestStatsCached(int $externalUserId, array $testIds): array
    {
        if (empty($testIds)) {
            return [];
        }

        $cacheKey = 'user_stats_' . $externalUserId;
        $cacheDir = self::USER_STATS_CACHE_DIR . substr(md5($cacheKey), 2, 2) . '/' . $cacheKey . '/';

        $cache = Cache::createInstance();
        if ($cache->initCache(self::USER_STATS_CACHE_TIME, $cacheKey, $cacheDir))
        {
            return $cache->getVars();
        }

        $cache->startDataCache(self::USER_STATS_CACHE_TIME, $cacheKey, $cacheDir);

        try
        {
            $userTestStats = $this->calculateUserTestStats($externalUserId, $testIds);
            $cache->endDataCache($userTestStats);
            return $userTestStats;
        }
        catch (\Exception $e)
        {
            $cache->abortDataCache();
            return [];
        }
    }

    /**
     * Вычисляет статистику попыток пользователя из БД
     *
     * @param int $externalUserId ID внешнего пользователя
     * @param array $testIds Массив ID тестов
     * @return array Массив статистики по тестам (даты хранятся как timestamp для корректной сериализации)
     */
    private function calculateUserTestStats(int $externalUserId, array $testIds): array
    {
        $dbAttempts = AttemptTable::getList([
            'filter' => [
                'TEST_ID' => $testIds,
                'EXTERNAL_USER_ID' => $externalUserId,
                '!STATUS' => ['IN_PROGRESS', 'CHECKING_AI']
            ],
            'select' => ['TEST_ID', 'STATUS', 'SCORE', 'MAX_SCORE', 'DATE_FINISH'],
        ]);

        $userTestStats = [];
        while ($attempt = $dbAttempts->fetch())
        {
            $testId = $attempt['TEST_ID'];

            if (!isset($userTestStats[$testId]))
            {
                $userTestStats[$testId] = [
                    'PASSED_AT_LEAST_ONCE' => false,
                    'LAST_SUCCESSFUL_FINISH_TIMESTAMP' => null,
                    'MAX_USER_SCORE' => 0,
                    'MAX_POSSIBLE_SCORE' => 0,
                    'BEST_ATTEMPT_TIMESTAMP' => null,
                    'TOTAL_ATTEMPTS' => 0,
                ];
            }

            $userTestStats[$testId]['TOTAL_ATTEMPTS']++;

            $attemptTimestamp = $attempt['DATE_FINISH'] ? $attempt['DATE_FINISH']->getTimestamp() : null;

            if ($attempt['STATUS'] === 'COMPLETED')
            {
                if (
                    $userTestStats[$testId]['LAST_SUCCESSFUL_FINISH_TIMESTAMP'] === null
                    || ($attemptTimestamp !== null && $attemptTimestamp > $userTestStats[$testId]['LAST_SUCCESSFUL_FINISH_TIMESTAMP'])
                ) {
                    $userTestStats[$testId]['LAST_SUCCESSFUL_FINISH_TIMESTAMP'] = $attemptTimestamp;
                }
                $userTestStats[$testId]['PASSED_AT_LEAST_ONCE'] = true;
            }

            // Определяем лучшую попытку: по SCORE, а при равных - по DATE_FINISH (более поздняя)
            $currentScore = (int)$attempt['SCORE'];
            $maxScore = (int)$userTestStats[$testId]['MAX_USER_SCORE'];
            $shouldUpdate = false;

            if ($currentScore > $maxScore)
            {
                $shouldUpdate = true;
            }
            elseif ($currentScore === $maxScore && $attemptTimestamp !== null)
            {
                // При равных SCORE берём более позднюю попытку
                if (
                    $userTestStats[$testId]['BEST_ATTEMPT_TIMESTAMP'] === null
                    || $attemptTimestamp > $userTestStats[$testId]['BEST_ATTEMPT_TIMESTAMP']
                ) {
                    $shouldUpdate = true;
                }
            }

            if ($shouldUpdate)
            {
                $userTestStats[$testId]['MAX_USER_SCORE'] = $currentScore;
                $userTestStats[$testId]['MAX_POSSIBLE_SCORE'] = (int)$attempt['MAX_SCORE'];
                $userTestStats[$testId]['BEST_ATTEMPT_TIMESTAMP'] = $attemptTimestamp;
            }
        }

        return $userTestStats;
    }

    /**
     * Возвращает список активных тестов с опциональной статистикой для указанного пользователя.
     *
     * @param int|null $externalUserId ID внешнего пользователя. Если null, статистика пользователя не будет включена.
     * @return Result Содержит массив 'TESTS' с данными тестов. В случае ошибки возвращает Error.
     */
    public function getTestList(?int $externalUserId = null): Result
    {
        $result = new Result();
        
        if (!Loader::includeModule('smartperftesting')) {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_MODULE_NOT_INSTALLED')));
        }


        $tests = [];
        try
        {
            $dbTests = TestTable::getList([
                'filter' => ['ACTIVE' => 'Y'],
                'order' => ['ID' => 'DESC'],
                'select' => ['ID', 'NAME', 'DESCRIPTION', 'PASSING_SCORE', 'DURATION', 'QUESTIONS_LIMIT']
            ]);

            $testIds = [];
            while ($test = $dbTests->fetch())
            {
                $tests[$test['ID']] = $test;
                $testIds[] = $test['ID'];
            }
            
            if ($externalUserId > 0 && !empty($testIds))
            {
                $userTestStats = $this->getUserTestStatsCached($externalUserId, $testIds);

                $threeMonthsAgoTimestamp = (new \Bitrix\Main\Type\DateTime())->add('-3 months')->getTimestamp();

                foreach ($tests as $testId => &$test)
                {
                    if (isset($userTestStats[$testId]))
                    {
                        $stats = $userTestStats[$testId];

                        // Проверка на срок давности успешного прохождения
                        if ($stats['PASSED_AT_LEAST_ONCE'] && $stats['LAST_SUCCESSFUL_FINISH_TIMESTAMP'] !== null && $stats['LAST_SUCCESSFUL_FINISH_TIMESTAMP'] < $threeMonthsAgoTimestamp)
                        {
                            $stats['PASSED_AT_LEAST_ONCE'] = false; // Срок истек, считаем, что не пройден
                        }

                        $test['USER_STATUS'] = $stats['PASSED_AT_LEAST_ONCE'] ? 'PASSED' : 'NOT_PASSED';
                        // Передаем максимальный балл и максимально возможный балл для отображения в статусе
                        $test['MAX_USER_SCORE'] = $stats['MAX_USER_SCORE'];
                        $test['MAX_POSSIBLE_SCORE'] = $stats['MAX_POSSIBLE_SCORE'];
                        // Форматируем строку результата
                        if ($stats['MAX_POSSIBLE_SCORE'] > 0)
                        {
                            $percent = round(($stats['MAX_USER_SCORE'] / $stats['MAX_POSSIBLE_SCORE']) * 100);
                            $test['BEST_RESULT_TEXT'] = Loc::getMessage(
                                'SMART_PERF_TESTING_LIST_BEST_RESULT_FORMAT',
                                [
                                    '#PERCENT#' => $percent,
                                    '#SCORE#' => $stats['MAX_USER_SCORE'],
                                    '#MAX_SCORE#' => $stats['MAX_POSSIBLE_SCORE']
                                ]
                            );
                        } else {
                            $test['BEST_RESULT_TEXT'] = Loc::getMessage('SMART_PERF_TESTING_LIST_NO_SCORE');
                        }
                    } else {
                        // Пользователь не проходил тест
                        $test['USER_STATUS'] = 'NOT_PASSED'; // Устанавливаем явно, чтобы статус отображался
                    }
                }
                unset($test); // Разрываем ссылку на последний элемент

                // Получаем количество вопросов для каждого теста (с кэшем)
                foreach ($tests as &$test) 
                {
                    $questionsData = $this->getTestQuestionsCountCached($test['ID']);
                    $test['TOTAL_QUESTIONS'] = $questionsData['TOTAL_QUESTIONS'];
                    $test['QUESTIONS_TO_SHOW'] = $questionsData['QUESTIONS_TO_SHOW'];
                }
                unset($test);

                // Получаем информацию о квоте для каждого теста
                $quotaService = new QuotaService();
                foreach ($tests as &$test)
                {
                    $quotaCheckResult = $quotaService->checkQuota($test['ID'], $externalUserId);
                    if ($quotaCheckResult->isSuccess())
                    {
                        $quotaData = $quotaCheckResult->getData();
                        $test['QUOTA_ATTEMPTS_USED'] = $quotaData['attempts_used'];
                        $test['QUOTA_MAX_ATTEMPTS'] = $quotaData['max_attempts'];
                        $test['QUOTA_CAN_START'] = $quotaData['can_start'];
                    }
                    else
                    {
                        $test['QUOTA_ATTEMPTS_USED'] = 0;
                        $test['QUOTA_MAX_ATTEMPTS'] = 0;
                        $test['QUOTA_CAN_START'] = true;
                    }
                }
                unset($test);
            }
            else
            {
                // Если пользователь не идентифицирован, ставим значения по умолчанию
                foreach ($tests as &$test)
                {
                    $test['QUOTA_ATTEMPTS_USED'] = 0;
                    $test['QUOTA_MAX_ATTEMPTS'] = 0;
                    $test['QUOTA_CAN_START'] = true;
                    
                    // Получаем количество вопросов для каждого теста (с кэшем)
                    $questionsData = $this->getTestQuestionsCountCached($test['ID']);
                    $test['TOTAL_QUESTIONS'] = $questionsData['TOTAL_QUESTIONS'];
                    $test['QUESTIONS_TO_SHOW'] = $questionsData['QUESTIONS_TO_SHOW'];
                }
                unset($test);
            }
            
            $tests = array_values($tests);

        } catch (\Exception $e) {
            return $result->addError(new Error($e->getMessage()));
        }

        return $result->setData(['TESTS' => $tests]);
    }
}
