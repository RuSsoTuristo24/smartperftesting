<?php
use Bitrix\Main\Loader;

// Явная регистрация классов с абсолютными путями
// Это гарантирует, что автозагрузчик найдет файлы независимо от настроек include_path
Loader::registerAutoLoadClasses(
    'smartperftesting',
    [
        // Internal Models
        'SmartPerfTesting\Internal\Model\TestTable' => 'lib/Internal/Model/TestTable.php',
        'SmartPerfTesting\Internal\Model\QuestionTable' => 'lib/Internal/Model/QuestionTable.php',
        'SmartPerfTesting\Internal\Model\OptionTable' => 'lib/Internal/Model/OptionTable.php',
        'SmartPerfTesting\Internal\Model\AttemptTable' => 'lib/Internal/Model/AttemptTable.php',
        'SmartPerfTesting\Internal\Model\UserAnswerTable' => 'lib/Internal/Model/UserAnswerTable.php',
        'SmartPerfTesting\Internal\Model\QuestionStatusTable' => 'lib/Internal/Model/QuestionStatusTable.php',
        'SmartPerfTesting\Internal\Model\ExternalUserTable' => 'lib/Internal/Model/ExternalUserTable.php',
        'SmartPerfTesting\Internal\Model\AuthCodeTable' => 'lib/Internal/Model/AuthCodeTable.php',
        'SmartPerfTesting\Internal\Model\UserTestQuotaTable' => 'lib/Internal/Model/UserTestQuotaTable.php',
        'SmartPerfTesting\Internal\Model\QuotaResetLogTable' => 'lib/Internal/Model/QuotaResetLogTable.php',
        'SmartPerfTesting\Internal\Model\RateLimitTable' => 'lib/Internal/Model/RateLimitTable.php',

        // Infrastructure
        'SmartPerfTesting\Infrastructure\Controller\Auth' => 'lib/Infrastructure/Controller/Auth.php',
        'SmartPerfTesting\Infrastructure\Agent\AuthCodeCleanupAgent' => 'lib/Infrastructure/Agent/AuthCodeCleanupAgent.php',
        'SmartPerfTesting\Infrastructure\Agent\RateLimitCleanupAgent' => 'lib/Infrastructure/Agent/RateLimitCleanupAgent.php',

        // Internal Services
        'SmartPerfTesting\Internal\Service\AiCheckService' => 'lib/Internal/Service/AiCheckService.php',
        'SmartPerfTesting\Internal\Service\AuthService' => 'lib/Internal/Service/AuthService.php',
        'SmartPerfTesting\Internal\Service\InstantCheckService' => 'lib/Internal/Service/InstantCheckService.php',
        'SmartPerfTesting\Internal\Service\PromptManager' => 'lib/Internal/Service/PromptManager.php',
        'SmartPerfTesting\Internal\Service\MarkdownFormatter' => 'lib/Internal/Service/MarkdownFormatter.php',
        'SmartPerfTesting\Internal\Service\ReportService' => 'lib/Internal/Service/ReportService.php',
        'SmartPerfTesting\Internal\Service\TestingEditService' => 'lib/Internal/Service/TestingEditService.php',
        'SmartPerfTesting\Internal\Service\QuestionService' => 'lib/Internal/Service/QuestionService.php',
        'SmartPerfTesting\Internal\Service\TestListService' => 'lib/Internal/Service/TestListService.php',
        'SmartPerfTesting\Internal\Service\TestService' => 'lib/Internal/Service/TestService.php',
        'SmartPerfTesting\Internal\Service\TestingPassService' => 'lib/Internal/Service/TestingPassService.php',
        'SmartPerfTesting\Internal\Service\Logger' => 'lib/Internal/Service/Logger.php',
        'SmartPerfTesting\Internal\Service\QuotaService' => 'lib/Internal/Service/QuotaService.php',
        'SmartPerfTesting\Internal\Service\RateLimitService' => 'lib/Internal/Service/RateLimitService.php',

        // Internal Access
        'SmartPerfTesting\Internal\Access\AccessChecker' => 'lib/Internal/Access/AccessChecker.php',

        // Internal Helper
        'SmartPerfTesting\Internal\Helper\QuestionSortHelper' => 'lib/Internal/Helper/QuestionSortHelper.php',

        // Internal Exception
        'SmartPerfTesting\Internal\Exception\TestPassException' => 'lib/Internal/Exception/TestPassException.php',
        'SmartPerfTesting\Internal\Exception\AuthException' => 'lib/Internal/Exception/AuthException.php',

        // External Libraries
        'Parsedown' => 'lib/External/Parsedown.php',
    ]
);

include('module_updater.php');