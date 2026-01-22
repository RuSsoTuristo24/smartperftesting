<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Localization\Loc;
use SmartPerfTesting\Internal\Model\QuestionTable;
use SmartPerfTesting\Internal\Model\OptionTable;
use SmartPerfTesting\Internal\Service\PromptManager;
use SmartPerfTesting\Internal\Service\Logger;
use Bitrix\Main\Error;
use Bitrix\Main\Result;

class InstantCheckService
{
    const MODULE_ID = 'smartperftesting';

    /**
     * Проверяет один ответ сразу после отправки
     * @param int $questionId
     * @param mixed $userAnswer
     * @param bool $saveAdminAiComment
     * @return Result ['is_correct' => bool, 'comment' => string]
     */
    public static function checkAnswer(int $questionId, $userAnswer, bool $saveAdminAiComment = false): Result
    {
        $result = new Result();
        Loc::loadMessages(__FILE__);
        $question = QuestionTable::getById($questionId)->fetch();
        if (!$question)
        {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_QUESTION_NOT_FOUND')));
        }

        // Для SINGLE/MULTI - проверяем через БД
        if (in_array($question['TYPE'], ['SINGLE', 'MULTI']))
        {
            $optionId = (int)$userAnswer;
            if ($optionId > 0)
            {
                $option = OptionTable::getById($optionId)->fetch();
                if ($option && $option['IS_CORRECT'] === 'Y')
                {
                    return $result->setData([
                        'is_correct' => true,
                        'comment' => Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_CORRECT')
                    ]);
                }
                else
                {
                    return $result->setData([
                        'is_correct' => false,
                        'comment' => Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_INCORRECT_SINGLE')
                    ]);
                }
            }
            return $result->setData([
                'is_correct' => false,
                'comment' => Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_SELECT_OPTION')
            ]);
        }

        // Для FREE - отправляем в AI
        if ($question['TYPE'] === 'FREE')
        {
            return self::checkFreeAnswer($question, $userAnswer, $saveAdminAiComment);
        }

        return $result->setData([
            'is_correct' => false,
            'comment' => Loc::getMessage('SMART_PERF_TESTING_UNKNOWN_QUESTION_TYPE_ERROR')
        ]);
    }

    /**
     * Проверка свободного ответа через AI
     * @param array $question
     * @param string $userAnswer
     * @param bool $saveAdminAiComment
     * @return Result ['is_correct' => bool, 'comment' => string, 'admin_comment' => string]
     */
    private static function checkFreeAnswer(array $question, string $userAnswer, bool $saveAdminAiComment): Result
    {
        $result = new Result(); // Инициализируем Result для этого метода тоже
        $apiKey = Option::get(self::MODULE_ID, 'api_key', '');

        // Заглушка без API ключа
        if (empty($apiKey)) {
            $isCorrect = mb_strlen($userAnswer) > 10;
            return $result->setData([
                'is_correct' => $isCorrect,
                'comment' => $isCorrect 
                    ? Loc::getMessage('SMART_PERF_TESTING_STUB_ANSWER_ACCEPTED') 
                    : Loc::getMessage('SMART_PERF_TESTING_STUB_ANSWER_TOO_SHORT')
            ]);
        }

        // Реальный запрос к AI
        $url = Option::get(self::MODULE_ID, 'llm_url', 'https://api.openai.com/v1/chat/completions');
        $model = Option::get(self::MODULE_ID, 'llm_model', 'gpt-4o');
        $temperature = (float)Option::get(self::MODULE_ID, 'llm_temperature', '0.1');

        $httpClient = new HttpClient();
        $httpClient->setHeader('Content-Type', 'application/json');
        $httpClient->setHeader('Authorization', 'Bearer ' . $apiKey);
        $httpClient->setTimeout(60);

        // Получаем системный промпт через PromptManager
        $systemPrompt = PromptManager::getPrompt();

        $questionContext = [
            'text' => $question['TEXT'],
            // Добавьте сюда схему, если она нужна
            // 'schema' => 'CREATE TABLE ...'
        ];

        // Очищаем user_answer от тегов, если пользователь их случайно ввёл
        $cleanUserAnswer = str_replace(
            ['<<<USER_ANSWER_START>>>', '<<<USER_ANSWER_END>>>'],
            '',
            (string)$userAnswer
        );

        // Оборачиваем ответ пользователя в теги для защиты от prompt injection
        $wrappedUserAnswer = "<<<USER_ANSWER_START>>>\n" 
            . trim($cleanUserAnswer) 
            . "\n<<<USER_ANSWER_END>>>";

        $userPromptData = [
            'question_context' => $questionContext,
            'reference_answer' => $question['REFERENCE_ANSWER'],
            'user_answer' => $wrappedUserAnswer,
        ];

        if (!empty($question['VALIDATION_RULES'])) {
            $userPromptData['validation_rules'] = $question['VALIDATION_RULES'];
        }

        $userPrompt = json_encode([$userPromptData], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $body = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'temperature' => $temperature
        ];

        if (strpos($model, 'gpt-4') !== false || strpos($model, 'gpt-3.5') !== false) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        // Логирование полного запроса к LLM
        Logger::log('llm_request_full', [
            'url' => $url,
            'model' => $model,
            'temperature' => $temperature,
            'system_prompt' => $systemPrompt,
            'user_prompt_json' => $userPrompt,
            'user_prompt_data' => $userPromptData,
            'full_request_body' => $body,
            'question_id' => $question['ID'],
        ], '/upload/smartperftesting/llm_requests.log');

        $response = $httpClient->post($url, json_encode($body));

        // Логирование ответа от LLM
        Logger::log('llm_response', [
            'http_status' => $httpClient->getStatus(),
            'raw_response' => $response,
            'question_id' => $question['ID'],
        ], '/upload/smartperftesting/llm_requests.log');

        if ($httpClient->getStatus() !== 200) {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_AI_CONNECTION_ERROR')));
        }

        $data = json_decode($response, true);
        $content = $data['choices'][0]['message']['content'] ?? '';

        // Очистка от markdown
        $content = preg_replace('/```json\s*/', '', $content);
        $content = preg_replace('/```\s*$/', '', $content);
        $content = trim($content);

        $resultsArray = json_decode($content, true); // Ожидаем массив результатов

        if (!is_array($resultsArray) || empty($resultsArray)) {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_AI_INVALID_RESPONSE') . ' (empty or invalid array)'));
        }

        $res = $resultsArray[0]; // Берем первый элемент массива

        if (!isset($res['is_correct'])) {
            return $result->addError(new Error(Loc::getMessage('SMART_PERF_TESTING_AI_INVALID_RESPONSE') . ' (missing is_correct)'));
        }

        // Нормализация is_correct
        $isCorrect = false;
        if ($res['is_correct'] === true || $res['is_correct'] === 'true' || $res['is_correct'] === 1) {
            $isCorrect = true;
        }

        $userComment = $res['user_comment'] ?? ($isCorrect ? Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_CORRECT') : Loc::getMessage('SMART_PERF_TESTING_INSTANT_CHECK_INCORRECT_FREE'));
        $adminComment = $saveAdminAiComment ? ($res['admin_comment'] ?? $userComment) : '';
        return $result->setData([
            'is_correct' => $isCorrect,
            'comment' => $userComment, // Для пользователя отдаем user_comment
            'admin_comment' => $adminComment // Для логов и отладки можно использовать admin_comment
        ]);
    }

    /**
     * Промпт для мгновенной проверки (более мягкий, с подсказками)
     */
    private static function getInstantCheckPrompt(): string
    {
        // Этот метод больше не используется, так как теперь мы используем PromptManager::getPrompt()
        // Оставляем его для справки, но можно удалить после проверки
        return <<<'PROMPT'
Ты эксперт-преподаватель, который проверяет ответы студентов в режиме реального времени.

ТВОЯ ЗАДАЧА:
Сравни ответ студента с эталонным и дай ОБУЧАЮЩУЮ обратную связь.

КРИТЕРИИ:
1. Если ответ содержит ВСЕ ключевые понятия → is_correct: true, похвали студента
2. Если ответ содержит ОСНОВНЫЕ понятия, но неполный → is_correct: true, укажи, что можно добавить
3. Если ответ частично верен, но упущены важные детали → is_correct: false, дай ПОДСКАЗКУ (не говори ответ прямо!)
4. Если ответ полностью неверный → is_correct: false, направь студента в правильную сторону

ВАЖНО:
- НЕ ГОВОРИ ОТВЕТ ПРЯМО! Давай подсказки намёками
- Будь доброжелательным, но честным
- Поощряй правильные мысли, даже если ответ неполный
- Если неверно — объясни ПОЧЕМУ, но не давай готовое решение

ФОРМАТ ОТВЕТА (строго JSON):
{
  "is_correct": true/false,
  "comment": "<обучающий комментарий на русском>"
}

Верни ТОЛЬКО JSON, без markdown.
PROMPT;
    }
}

