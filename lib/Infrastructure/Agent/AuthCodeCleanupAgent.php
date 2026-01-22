<?php
namespace SmartPerfTesting\Infrastructure\Agent;

use Bitrix\Main\Type\DateTime;
use SmartPerfTesting\Internal\Model\AuthCodeTable;

/**
 * Агент для выполнения периодической очистки устаревших и неиспользованных кодов аутентификации.
 */
class AuthCodeCleanupAgent
{
    /**
     * Агент для удаления просроченных и неиспользованных кодов авторизации.
     *
     * @return string Возвращает строку для повторного запуска агента Bitrix.
     */
    public static function cleanExpiredCodes()
    {
        $currentTime = new DateTime();

        $filter = [
            '<DATE_EXPIRE' => $currentTime,
            'IS_USED' => 'N',
        ];

        $codesToDelete = AuthCodeTable::getList([
            'filter' => $filter,
            'select' => ['ID']
        ])->fetchAll();

        foreach ($codesToDelete as $code)
        {
            AuthCodeTable::delete($code['ID']);
        }

        // Агент будет запускаться снова через 60 минут (3600 секунд)
        return "\SmartPerfTesting\Infrastructure\Agent\AuthCodeCleanupAgent::cleanExpiredCodes();";
    }
}
