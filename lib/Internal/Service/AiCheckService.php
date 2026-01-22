<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Type\DateTime;
use SmartPerfTesting\Internal\Model\AttemptTable;
use SmartPerfTesting\Internal\Model\UserAnswerTable;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Model\TestTable;

class AiCheckService
{
    const MODULE_ID = 'smartperftesting';

    /**
     * Проверяет попытку прохождения теста через LLM
     * @param int $attemptId
     * @return bool
     */
    public static function checkAttempt(int $attemptId): bool
    {
        $attempt = AttemptTable::getById($attemptId)->fetch();
        if (!$attempt)
        {
            return false;
        }

        $test = TestTable::getById($attempt['TEST_ID'])->fetch();
        if (!$test)
        {
            return false;
        }
        $saveAdminAiComment = ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'Y';

        // 1. Собираем данные для промпта
        $answers = UserAnswerTable::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => [
                '*',
                'QUESTION_TEXT' => 'QUESTION.TEXT',
                'QUESTION_TYPE' => 'QUESTION.TYPE',
                'QUESTION_REF_ANSWER' => 'QUESTION.REFERENCE_ANSWER',
                'QUESTION_VALIDATION_RULES' => 'QUESTION.VALIDATION_RULES' // Добавляем новое поле
            ]
        ])->fetchAll();

        $promptData = [];
        $totalPossibleScore = 0;
        $autoScore = 0;

        foreach ($answers as $ans)
        {
            $totalPossibleScore++; // 1 вопрос = 1 балл
            
            // Для SINGLE/MULTI вопросов считаем баллы сразу (автоматически)
            if (in_array($ans['QUESTION_TYPE'], ['SINGLE', 'MULTI']))
            {
                $isCorrect = 'N';
                if ($ans['OPTION_ID'] > 0)
                {
                    $option = OptionTable::getById($ans['OPTION_ID'])->fetch();
                    if ($option && $option['IS_CORRECT'] === 'Y')
                    {
                        $isCorrect = 'Y';
                        $autoScore++; // +1 балл за верный ответ
                    }
                }
                // Обновляем статус ответа сразу
                UserAnswerTable::update($ans['ID'], ['IS_CORRECT' => $isCorrect]);
                continue; 
            }

            // Для FREE вопросов готовим данные для AI
            $promptData[] = [
                'id' => $ans['ID'],
                'question' => $ans['QUESTION_TEXT'],
                'reference_answer' => $ans['QUESTION_REF_ANSWER'],
                'user_answer' => $ans['USER_TEXT'],
                'validation_rules' => $ans['QUESTION_VALIDATION_RULES'] ?? null // Добавляем новое поле
            ];
        }

        // Если есть вопросы для AI, отправляем их
        $aiScore = 0;
        if (!empty($promptData)) {
            $aiResults = self::sendToLlm($promptData);
            
            foreach ($aiResults as $result)
            {
                $isCorrect = ($result['is_correct'] === true || $result['is_correct'] === 'true' || $result['is_correct'] === 1) ? 'Y' : 'N';
                
                $updateFields = [
                    'IS_CORRECT' => $isCorrect,
                    'AI_COMMENT' => $result['user_comment'] ?? ''
                ];

                if ($saveAdminAiComment)
                {
                    $updateFields['ADMIN_AI_COMMENT'] = $result['admin_comment'] ?? '';
                }

                UserAnswerTable::update($result['id'], $updateFields);

                if ($isCorrect === 'Y')
                {
                    $aiScore++; // +1 балл за верный ответ
                }
            }
        }

        // 2. Финализируем попытку
        $finalScore = $autoScore + $aiScore;
        $passingScorePercent = 0;
        
        $test = TestTable::getById($attempt['TEST_ID'])->fetch();
        if ($test)
        {
            $passingScorePercent = (int)$test['PASSING_SCORE'];
        }

        // Определяем статус на основе процента (1 вопрос = 1 балл)
        $status = ($finalScore >= ($totalPossibleScore * $passingScorePercent / 100)) ? 'COMPLETED' : 'FAILED';

        AttemptTable::update($attemptId, [
            'STATUS' => $status,
            'SCORE' => $finalScore, // Количество правильных ответов
            'MAX_SCORE' => $totalPossibleScore, // Общее количество вопросов
            'DATE_FINISH' => new DateTime()
        ]);

        // Инвалидируем кэш статистики пользователя после AI проверки
        TestListService::invalidateUserStatsCache($attempt['EXTERNAL_USER_ID']);

        return true;
    }

    /**
     * Отправка запроса в LLM
     */
    private static function sendToLlm(array $questions): array
    {
        $apiKey = Option::get(self::MODULE_ID, 'api_key', '');
        
        // ЗАГЛУШКА ДЛЯ ТЕСТА (пока нет реального ключа)
        if (empty($apiKey))
        {
            AddMessage2Log("[SmartPerfTesting] AI Check: работа в режиме заглушки (API ключ не указан)");
            $results = [];
            foreach ($questions as $q)
            {
                // Эмуляция: если ответ длиннее 10 символов, считаем верным
                $isCorrect = mb_strlen($q['user_answer']) > 10;
                $results[] = [
                    'id' => $q['id'],
                    'is_correct' => $isCorrect,
                    'comment' => $isCorrect 
                        ? 'Ответ принят (режим заглушки: проверка длины пройдена).' 
                        : 'Ответ слишком короткий (режим заглушки: минимум 10 символов).'
                ];
            }
            return $results;
        }

        // Реальный запрос к AI
        $url = Option::get(self::MODULE_ID, 'llm_url', 'https://api.openai.com/v1/chat/completions');
        $model = Option::get(self::MODULE_ID, 'llm_model', 'gpt-4o');

        $httpClient = new HttpClient();
        $httpClient->setHeader('Content-Type', 'application/json');
        $httpClient->setHeader('Authorization', 'Bearer ' . $apiKey);
        $httpClient->setTimeout(90);

        // Загружаем системный промпт из файла
        $systemPrompt = PromptManager::getPrompt();
        
        // Формируем пользовательский промпт для каждого вопроса в виде JSON-объекта
        $individualQuestionPrompts = [];
        foreach ($questions as $q)
        {
            $questionContext = [
                'text' => $q['question'],
                // Если есть схема, добавить сюда
                // 'schema' => 'CREATE TABLE ...'
            ];

            $item = [
                'id' => $q['id'],
                'question_context' => $questionContext,
                'reference_answer' => $q['reference_answer'],
                'user_answer' => $q['user_answer'],
            ];

            if (!empty($q['validation_rules'])) {
                $item['validation_rules'] = $q['validation_rules']; // Передаем правила как есть, LLM их распарсит
            }

            $individualQuestionPrompts[] = $item;
        }
        
        $userPrompt = "Проверь следующие ответы:\n\n" . json_encode($individualQuestionPrompts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $temperature = (float)Option::get(self::MODULE_ID, 'llm_temperature', '0.1');
        
        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'temperature' => $temperature
        ];


        // JSON mode только для моделей OpenAI, которые его поддерживают
        if (strpos($model, 'gpt-4') !== false || strpos($model, 'gpt-3.5') !== false) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        // Логируем запрос (без API ключа)
        AddMessage2Log("[SmartPerfTesting] AI Check: отправка запроса к " . $url . " (модель: " . $model . ", вопросов: " . count($questions) . ")");

        $response = $httpClient->post($url, json_encode($body));
        
        if ($httpClient->getStatus() !== 200) {
            $errorMsg = "AI Check Error: HTTP " . $httpClient->getStatus() . " | Response: " . mb_substr($response, 0, 500);
            AddMessage2Log("[SmartPerfTesting] " . $errorMsg);
            
            // Fallback: помечаем все ответы как требующие ручной проверки
            return self::createFallbackResults($questions, 'Ошибка связи с AI (HTTP ' . $httpClient->getStatus() . '). Требуется ручная проверка.');
        }

        $data = json_decode($response, true);
        
        if (!isset($data['choices'][0]['message']['content'])) {
            AddMessage2Log("[SmartPerfTesting] AI Check Error: некорректная структура ответа от API");
            return self::createFallbackResults($questions, 'Некорректный ответ от AI. Требуется ручная проверка.');
        }
        
        $content = $data['choices'][0]['message']['content'];
        
        // Очистка от markdown обертки (```json ... ```)
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        $content = trim($content);
        
        // Парсинг JSON
        $resultsArray = json_decode($content, true);

        if (!is_array($resultsArray)) {
            AddMessage2Log("[SmartPerfTesting] AI Check Error: не удалось распарсить JSON. Ответ AI: " . mb_substr($content, 0, 500));
            return self::createFallbackResults($questions, 'AI вернул некорректный формат. Требуется ручная проверка.');
        }

        // Валидация структуры ответа и обогащение результатами
        $validatedResults = self::validateAiResults($resultsArray, $questions);
        
        AddMessage2Log("[SmartPerfTesting] AI Check: успешно обработано " . count($validatedResults) . " ответов");
        
        return $validatedResults;
    }
    
    /**
     * Валидация результатов от AI и извлечение user_comment/admin_comment
     */
    private static function validateAiResults(array $aiResults, array $originalQuestions): array
    {
        $validatedResults = [];
        $originalIds = array_column($originalQuestions, 'id');
        
        foreach ($aiResults as $result) {
            // Проверка наличия обязательных полей
            if (!isset($result['id']) || !isset($result['is_correct'])) {
                AddMessage2Log("[SmartPerfTesting] AI Check Warning: пропущен ответ без ID или is_correct");
                continue;
            }
            
            // Проверка, что ID из ответа AI соответствует отправленным вопросам
            if (!in_array($result['id'], $originalIds)) {
                AddMessage2Log("[SmartPerfTesting] AI Check Warning: AI вернул неизвестный ID: " . $result['id']);
                continue;
            }
            
            // Нормализация is_correct (AI может вернуть строку "true"/"false" или число 1/0)
            $isCorrect = false;
            if ($result['is_correct'] === true || $result['is_correct'] === 'true' || $result['is_correct'] === 1 || $result['is_correct'] === '1')
            {
                $isCorrect = true;
            }
            
            $userComment = $result['user_comment'] ?? ($isCorrect ? 'Ответ принят.' : 'Ответ не принят.');
            $adminComment = $result['admin_comment'] ?? $userComment; // Если admin_comment нет, используем user_comment

            $validatedResults[] = [
                'id' => (int)$result['id'],
                'is_correct' => $isCorrect,
                'user_comment' => trim($userComment),
                'admin_comment' => trim($adminComment),
            ];
        }
        
        // Проверяем, что AI ответил на все вопросы
        $answeredIds = array_column($validatedResults, 'id');
        $missedIds = array_diff($originalIds, $answeredIds);
        
        if (!empty($missedIds))
        {
            AddMessage2Log("[SmartPerfTesting] AI Check Warning: AI не ответил на вопросы с ID: " . implode(', ', $missedIds));
            
            // Добавляем fallback для пропущенных вопросов
            foreach ($missedIds as $missedId)
            {
                $validatedResults[] = [
                    'id' => $missedId,
                    'is_correct' => false,
                    'user_comment' => 'AI не смог проверить этот ответ. Требуется ручная проверка.',
                    'admin_comment' => 'AI не смог проверить этот ответ. Требуется ручная проверка.'
                ];
            }
        }
        
        return $validatedResults;
    }
    
    /**
     * Создание fallback результатов при ошибке AI
     */
    private static function createFallbackResults(array $questions, string $errorMessage): array
    {
        $results = [];
        foreach ($questions as $q)
        {
            $results[] = [
                'id' => $q['id'],
                'is_correct' => false, // По умолчанию считаем неверным, чтобы не завышать оценку
                'user_comment' => $errorMessage, // Используем как user_comment
                'admin_comment' => $errorMessage // Используем как admin_comment
            ];
        }
        return $results;
    }
}

