<?php
namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Config\Option;

/**
 * Простой логгер для отладки модуля smartperftesting.
 *
 * Логирование включается/выключается опцией модуля smartperftesting: enable_debug_log (Y/N).
 * По умолчанию пишет в /upload/smartperftesting/logs.txt, но путь можно переопределить параметром.
 * 
 * ВАЖНО: Все логи также параллельно записываются в универсальный файл /upload/smartperftesting/universal.log
 * для удобного анализа всех событий в хронологическом порядке.
 */
class Logger
{
    private const OPTION_KEY = 'enable_debug_log';
    private const LOG_FILE = '/upload/smartperftesting/logs.txt';
    private const UNIVERSAL_LOG_FILE = '/upload/smartperftesting/universal.log';

    /**
     * Логирует произвольные данные с тегом.
     *
     * @param string      $tag              Краткий тег/название события
     * @param mixed       $data             Данные для логирования
     * @param string|null $fileRelativePath Относительный путь к файлу (от DOCUMENT_ROOT).
     *                                      Если не указан, используется значение по умолчанию.
     */
    public static function log(string $tag, $data, ?string $fileRelativePath = null): void
    {
        if (!self::isEnabled())
        {
            return;
        }

        $payload = [
            'time' => date('Y-m-d H:i:s'),
            'tag' => $tag,
            'data' => $data,
            'log_file' => $fileRelativePath ?: self::LOG_FILE, // Добавляем информацию о файле назначения
        ];

        $logEntry = print_r(['SPT' => $payload], true) . "\n==\n";

        // ✅ Записываем в указанный файл (или файл по умолчанию)
        $relativePath = $fileRelativePath ?: self::LOG_FILE;
        $filePath = $_SERVER['DOCUMENT_ROOT'] . $relativePath;
        $f = @fopen($filePath, 'ab');
        if ($f)
        {
            fwrite($f, $logEntry);
            fclose($f);
        }

        // ✅ Параллельно записываем в универсальный файл для анализа
        $universalFilePath = $_SERVER['DOCUMENT_ROOT'] . self::UNIVERSAL_LOG_FILE;
        $universalFile = @fopen($universalFilePath, 'ab');
        if ($universalFile)
        {
            fwrite($universalFile, $logEntry);
            fclose($universalFile);
        }
    }

    private static function isEnabled(): bool
    {
        return Option::get('smartperftesting', self::OPTION_KEY, 'N') === 'Y';
    }
}


