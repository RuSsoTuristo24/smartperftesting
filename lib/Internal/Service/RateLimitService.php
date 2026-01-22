<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Context;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Type\DateTime;
use SmartPerfTesting\Internal\Model\RateLimitTable;
use SmartPerfTesting\Internal\Exception\AuthException;

Loc::loadMessages(__FILE__);

/**
 * Сервис Rate Limiting для защиты от brute-force атак.
 *
 * Хранит количество попыток в БД по ключу IP + ACTION_TYPE.
 * Лимит: 5 попыток за 5 минут.
 * После исчерпания лимита блокирует до истечения временного окна.
 *
 * @package SmartPerfTesting\Internal\Service
 */
class RateLimitService
{
    /**
     * Максимальное количество попыток в окне.
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * Длина временного окна в минутах.
     */
    private const WINDOW_MINUTES = 5;

    /**
     * Типы действий для rate limiting.
     */
    public const ACTION_IDENTIFY = 'identify';
    public const ACTION_CHECK_CODE = 'check_code';
    public const ACTION_GENERATE_CODE = 'generate_code';
    public const ACTION_SAVE_MANUAL = 'save_manual';
    public const ACTION_COMPLETE_IDENTIFICATION = 'complete_identification';

    /**
     * Проверяет, разрешено ли выполнить действие (не превышен ли лимит).
     * Если лимит не превышен, увеличивает счётчик попыток.
     *
     * @param string $actionType Тип действия (одна из констант ACTION_*).
     * @param string|null $ipAddress IP-адрес (если null, определяется автоматически).
     * @return bool true если действие разрешено, false если лимит превышен.
     */
    public function checkAndIncrement(string $actionType, ?string $ipAddress = null): bool
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();
        $now = new DateTime();
        $windowStart = $this->getWindowStart($now);

        // Пытаемся получить текущую запись
        $record = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
                'ACTION_TYPE' => $actionType,
            ],
            'limit' => 1,
        ])->fetch();

        if ($record) {
            $recordWindowStart = $record['WINDOW_START'];

            // Проверяем, не истекло ли временное окно
            if ($recordWindowStart->getTimestamp() < $windowStart->getTimestamp()) {
                // Окно истекло, сбрасываем счётчик
                RateLimitTable::update($record['ID'], [
                    'ATTEMPTS_COUNT' => 1,
                    'WINDOW_START' => $now,
                    'LAST_ATTEMPT' => $now,
                ]);

                // TODO: Логирование для отладки, можно удалить в продакшене
                Logger::log('rate_limit_window_reset', [
                    'ip' => $ipAddress,
                    'action' => $actionType,
                    'old_window_start' => $recordWindowStart->toString(),
                    'new_window_start' => $now->toString(),
                ], '/upload/smartperftesting/rate_limit.log');

                return true;
            }

            // Проверяем лимит
            if ((int)$record['ATTEMPTS_COUNT'] >= self::MAX_ATTEMPTS) {
                // Лимит превышен
                $remainingSeconds = $this->getRemainingBlockTime($recordWindowStart);

                // TODO: Логирование для отладки, можно удалить в продакшене
                Logger::log('rate_limit_exceeded', [
                    'ip' => $ipAddress,
                    'action' => $actionType,
                    'attempts' => $record['ATTEMPTS_COUNT'],
                    'remaining_seconds' => $remainingSeconds,
                ], '/upload/smartperftesting/rate_limit.log');

                return false;
            }

            // Увеличиваем счётчик
            RateLimitTable::update($record['ID'], [
                'ATTEMPTS_COUNT' => (int)$record['ATTEMPTS_COUNT'] + 1,
                'LAST_ATTEMPT' => $now,
            ]);

            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('rate_limit_increment', [
                'ip' => $ipAddress,
                'action' => $actionType,
                'attempts' => (int)$record['ATTEMPTS_COUNT'] + 1,
                'max' => self::MAX_ATTEMPTS,
            ], '/upload/smartperftesting/rate_limit.log');

            return true;
        }

        // Записи нет, создаём новую
        $addResult = RateLimitTable::add([
            'IP_ADDRESS' => $ipAddress,
            'ACTION_TYPE' => $actionType,
            'ATTEMPTS_COUNT' => 1,
            'WINDOW_START' => $now,
            'LAST_ATTEMPT' => $now,
        ]);

        if (!$addResult->isSuccess()) {
            // Возможен race condition - запись уже создана другим процессом
            // Пробуем снова проверить и увеличить
            return $this->checkAndIncrement($actionType, $ipAddress);
        }

        // TODO: Логирование для отладки, можно удалить в продакшене
        Logger::log('rate_limit_new_record', [
            'ip' => $ipAddress,
            'action' => $actionType,
        ], '/upload/smartperftesting/rate_limit.log');

        return true;
    }

    /**
     * Проверяет, заблокирован ли IP для данного действия.
     * НЕ увеличивает счётчик.
     *
     * @param string $actionType Тип действия.
     * @param string|null $ipAddress IP-адрес.
     * @return bool true если заблокирован, false если разрешён.
     */
    public function isBlocked(string $actionType, ?string $ipAddress = null): bool
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();
        $now = new DateTime();
        $windowStart = $this->getWindowStart($now);

        $record = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
                'ACTION_TYPE' => $actionType,
            ],
            'limit' => 1,
        ])->fetch();

        if (!$record) {
            return false;
        }

        $recordWindowStart = $record['WINDOW_START'];

        // Если окно истекло, не заблокирован
        if ($recordWindowStart->getTimestamp() < $windowStart->getTimestamp()) {
            return false;
        }

        // Проверяем лимит
        return (int)$record['ATTEMPTS_COUNT'] >= self::MAX_ATTEMPTS;
    }

    /**
     * Возвращает количество оставшихся попыток.
     *
     * @param string $actionType Тип действия.
     * @param string|null $ipAddress IP-адрес.
     * @return int Количество оставшихся попыток.
     */
    public function getRemainingAttempts(string $actionType, ?string $ipAddress = null): int
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();
        $now = new DateTime();
        $windowStart = $this->getWindowStart($now);

        $record = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
                'ACTION_TYPE' => $actionType,
            ],
            'limit' => 1,
        ])->fetch();

        if (!$record) {
            return self::MAX_ATTEMPTS;
        }

        $recordWindowStart = $record['WINDOW_START'];

        // Если окно истекло, лимит сброшен
        if ($recordWindowStart->getTimestamp() < $windowStart->getTimestamp()) {
            return self::MAX_ATTEMPTS;
        }

        return max(0, self::MAX_ATTEMPTS - (int)$record['ATTEMPTS_COUNT']);
    }

    /**
     * Возвращает время до разблокировки в секундах.
     *
     * @param string $actionType Тип действия.
     * @param string|null $ipAddress IP-адрес.
     * @return int Секунды до разблокировки (0 если не заблокирован).
     */
    public function getBlockTimeRemaining(string $actionType, ?string $ipAddress = null): int
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();

        $record = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
                'ACTION_TYPE' => $actionType,
            ],
            'limit' => 1,
        ])->fetch();

        if (!$record || (int)$record['ATTEMPTS_COUNT'] < self::MAX_ATTEMPTS) {
            return 0;
        }

        return $this->getRemainingBlockTime($record['WINDOW_START']);
    }

    /**
     * Сбрасывает счётчик для IP и действия.
     * Используется после успешной авторизации.
     *
     * @param string $actionType Тип действия.
     * @param string|null $ipAddress IP-адрес.
     * @return void
     */
    public function reset(string $actionType, ?string $ipAddress = null): void
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();

        $record = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
                'ACTION_TYPE' => $actionType,
            ],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();

        if ($record) {
            RateLimitTable::delete($record['ID']);

            // TODO: Логирование для отладки, можно удалить в продакшене
            Logger::log('rate_limit_reset', [
                'ip' => $ipAddress,
                'action' => $actionType,
            ], '/upload/smartperftesting/rate_limit.log');
        }
    }

    /**
     * Сбрасывает все счётчики для IP (все типы действий).
     *
     * @param string|null $ipAddress IP-адрес.
     * @return void
     */
    public function resetAll(?string $ipAddress = null): void
    {
        $ipAddress = $ipAddress ?? $this->getClientIp();

        $records = RateLimitTable::getList([
            'filter' => [
                'IP_ADDRESS' => $ipAddress,
            ],
            'select' => ['ID'],
        ])->fetchAll();

        foreach ($records as $record) {
            RateLimitTable::delete($record['ID']);
        }

        // TODO: Логирование для отладки, можно удалить в продакшене
        Logger::log('rate_limit_reset_all', [
            'ip' => $ipAddress,
            'count' => count($records),
        ], '/upload/smartperftesting/rate_limit.log');
    }

    /**
     * Удаляет устаревшие записи (старше 1 часа).
     * Вызывается агентом.
     *
     * @return int Количество удалённых записей.
     */
    public function cleanupExpired(): int
    {
        $oneHourAgo = (new DateTime())->add('-1 hour');

        $records = RateLimitTable::getList([
            'filter' => [
                '<WINDOW_START' => $oneHourAgo,
            ],
            'select' => ['ID'],
        ])->fetchAll();

        $count = 0;
        foreach ($records as $record) {
            $deleteResult = RateLimitTable::delete($record['ID']);
            if ($deleteResult->isSuccess()) {
                $count++;
            }
        }

        if ($count > 0) {
            Logger::log('rate_limit_cleanup', [
                'deleted' => $count,
            ], '/upload/smartperftesting/rate_limit.log');
        }

        return $count;
    }

    /**
     * Выбрасывает исключение, если лимит превышен.
     *
     * @param string $actionType Тип действия.
     * @param string|null $ipAddress IP-адрес.
     * @throws AuthException Если лимит превышен.
     */
    public function checkOrThrow(string $actionType, ?string $ipAddress = null): void
    {
        if (!$this->checkAndIncrement($actionType, $ipAddress)) {
            $remainingSeconds = $this->getBlockTimeRemaining($actionType, $ipAddress);
            $remainingMinutes = ceil($remainingSeconds / 60);

            throw new AuthException(
                Loc::getMessage('SMART_PERF_TESTING_RATE_LIMIT_EXCEEDED', [
                    '#MINUTES#' => $remainingMinutes,
                ])
            );
        }
    }

    /**
     * Получает IP-адрес клиента.
     *
     * @return string
     */
    private function getClientIp(): string
    {
        $request = Context::getCurrent()->getRequest();

        // Проверяем заголовки прокси (в порядке приоритета)
        $headers = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR',
        ];

        foreach ($headers as $header) {
            $ip = $request->getServer()->get($header);
            if ($ip) {
                // X-Forwarded-For может содержать несколько IP через запятую
                $ips = explode(',', $ip);
                $ip = trim($ips[0]);

                // Валидируем IP
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }

    /**
     * Вычисляет начало временного окна (5 минут назад от текущего момента).
     *
     * @param DateTime $now Текущее время.
     * @return DateTime
     */
    private function getWindowStart(DateTime $now): DateTime
    {
        return (clone $now)->add('-' . self::WINDOW_MINUTES . ' minutes');
    }

    /**
     * Вычисляет оставшееся время блокировки в секундах.
     *
     * @param DateTime $windowStart Начало временного окна.
     * @return int
     */
    private function getRemainingBlockTime(DateTime $windowStart): int
    {
        $windowEndTimestamp = $windowStart->getTimestamp() + (self::WINDOW_MINUTES * 60);
        $now = time();

        return max(0, $windowEndTimestamp - $now);
    }

    /**
     * Возвращает максимальное количество попыток.
     *
     * @return int
     */
    public static function getMaxAttempts(): int
    {
        return self::MAX_ATTEMPTS;
    }

    /**
     * Возвращает длину временного окна в минутах.
     *
     * @return int
     */
    public static function getWindowMinutes(): int
    {
        return self::WINDOW_MINUTES;
    }
}
