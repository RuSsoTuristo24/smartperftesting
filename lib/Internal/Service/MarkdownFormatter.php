<?php
namespace SmartPerfTesting\Internal\Service;

use Parsedown;

class MarkdownFormatter
{
    private static $parsedown = null;

    /**
     * Получить экземпляр Parsedown
     */
    private static function getParsedown()
    {
        if (self::$parsedown === null)
        {
            self::$parsedown = new Parsedown();
            self::$parsedown->setSafeMode(true); // Защита от XSS
        }
        return self::$parsedown;
    }

    /**
     * Преобразовать Markdown в HTML
     * 
     * @param string $markdown
     * @return string
     */
    public static function toHtml($markdown)
    {
        if (empty($markdown))
        {
            return '';
        }

        $parsedown = self::getParsedown();
        return $parsedown->text($markdown);
    }

    /**
     * Обработать HTML с добавлением свернутых блоков кода
     * 
     * @param string $html
     * @param int $collapseThreshold Количество строк, после которого блок сворачивается
     * @return string
     */
    public static function processCodeBlocks($html, $collapseThreshold = 0)
    {
        // Находим все блоки <pre><code>...</code></pre>
        return preg_replace_callback(
            '/<pre><code(?:\s+class="language-(\w+)")?>(.*?)<\/code><\/pre>/s',
            function($matches) use ($collapseThreshold)
            {
                $language = $matches[1] ?? 'plaintext';
                $code = trim($matches[2]); // Добавляем trim()
                $lineCount = substr_count($code, "\n") + 1;

                // Если код короткий, оставляем как есть
                if ($lineCount <= $collapseThreshold)
                {
                    return sprintf(
                        '<pre><code class="language-%s">%s</code></pre>',
                        htmlspecialchars($language),
                        $code
                    );
                }

                // Если длинный, делаем сворачиваемым
                return sprintf(
					' <div class="code-block-collapsible" data-lines="%d"><button
                                    class="code-toggle ui-btn --air --style-selection ui-btn-no-caps ui-btn-sm"
                            >
                                <span class="ui-btn-text">
                                    <span class="ui-btn-text-inner">Показать код (%d %s)</span>
                                </span>
                            </button>
                            <pre class="code-content" style="display: none;"><code class="language-%s">%s</code></pre>
                            </div>',
                    $lineCount,
                    $lineCount,
                    self::pluralize($lineCount, 'строка', 'строки', 'строк'),
                    htmlspecialchars($language),
                    $code
                );
            },
            $html
        );
    }

    /**
     * Плюрализация русских слов
     */
    private static function pluralize($number, $one, $two, $five)
    {
        $number = abs($number) % 100;
        $n1 = $number % 10;
        
        if ($number > 10 && $number < 20)
        {
            return $five;
        }
        if ($n1 > 1 && $n1 < 5)
        {
            return $two;
        }
        if ($n1 == 1)
        {
            return $one;
        }
        return $five;
    }

    /**
     * Полная обработка Markdown с коллапсом кода
     * 
     * @param string $markdown
     * @param int $collapseThreshold
     * @return string
     */
    public static function format($markdown, $collapseThreshold = 4)
    {
        $html = self::toHtml($markdown);
        return self::processCodeBlocks($html, $collapseThreshold);
    }
}

