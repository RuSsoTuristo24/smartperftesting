<?php
namespace SmartPerfTesting\Infrastructure\Agent;

use SmartPerfTesting\Internal\Service\RateLimitService;

/**
 * Агент для очистки устаревших записей Rate Limiting.
 * Запускается каждые 30 минут.
 *
 * @package SmartPerfTesting\Infrastructure\Agent
 */
class RateLimitCleanupAgent
{
    /**
     * Очищает устаревшие записи rate limiting (старше 1 часа).
     *
     * @return string Имя агента для повторного запуска.
     */
    public static function cleanExpiredRecords(): string
    {
        try {
            $service = new RateLimitService();
            $service->cleanupExpired();
        } catch (\Exception $e) {
            // Логируем ошибку, но не прерываем работу агента
            // TODO: Логирование для отладки, можно удалить в продакшене
            \SmartPerfTesting\Internal\Service\Logger::log('rate_limit_cleanup_error', [
                'error' => $e->getMessage(),
            ], '/upload/smartperftesting/rate_limit.log');
        }

        // Возвращаем имя агента для повторного запуска через 30 минут
        return __CLASS__ . '::cleanExpiredRecords();';
    }
}
