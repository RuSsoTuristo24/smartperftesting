<?php
namespace SmartPerfTesting\Internal\Access;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use SmartPerfTesting\Internal\Model\ExternalUserTable;
use SmartPerfTesting\Internal\Service\Logger;

/**
 * Класс для проверки прав доступа пользователей.
 */
class AccessChecker
{
    /**
     * Кэш для EXTERNAL_USER_ID в рамках одного запроса.
     *
     * @var int|null
     */
    private static ?int $currentExternalId = null;

    /**
     * Получает EXTERNAL_ID пользователя, восстанавливая его из сессии или из БД через $USER.
     * Если PHP-сессия сбросилась, но пользователь авторизован через Bitrix ($USER),
     * метод восстанавливает EXTERNAL_ID из таблицы ExternalUserTable по BITRIX_USER_ID.
     *
     * Использует static кэширование для оптимизации множественных вызовов в рамках одного запроса.
     *
     * @return int EXTERNAL_ID пользователя или 0, если не найден.
     */
    public static function getExternalUserId(): int
    {
        // Возвращаем кэшированное значение, если оно уже было вычислено в рамках этого запроса
        if (self::$currentExternalId !== null)
        {
            return self::$currentExternalId;
        }

        global $USER;
        
        // ✅ Используем Bitrix API для работы с сессией (сессия управляется автоматически)
        $session = Application::getInstance()->getSession();
        
        // 1. Пытаемся получить EXTERNAL_ID из сессии
        $externalUserId = (int)($session->get('SMART_PERF_TESTING_EXTERNAL_USER_ID') ?? 0);
        
        if ($externalUserId > 0)
        {
            // ✅ Сбрасываем флаг явного logout, если пользователь найден в сессии
            $session->remove('SMART_PERF_TESTING_EXPLICIT_LOGOUT');
            self::$currentExternalId = $externalUserId;
            return $externalUserId;
        }
        
        // 2. Проверяем, был ли явный logout - если да, не восстанавливаем сессию из БД
        if ($session->get('SMART_PERF_TESTING_EXPLICIT_LOGOUT'))
        {
            Logger::log('access_external_id_restore_prevented', [
                'reason' => 'explicit_logout_flag_set',
            ], '/upload/smartperftesting/access_log.txt');
            self::$currentExternalId = 0;
            return 0;
        }
        
        // 3. Если сессия пуста, но пользователь авторизован через Bitrix, восстанавливаем из БД
        if (is_object($USER) && $USER->IsAuthorized())
        {
            $bitrixUserId = (int)$USER->GetID();
            
            if ($bitrixUserId > 0)
            {
                $extUser = ExternalUserTable::getList([
                    'filter' => ['BITRIX_USER_ID' => $bitrixUserId],
                    'select' => ['EXTERNAL_ID'],
                    'limit' => 1
                ])->fetch();
                
                if ($extUser && !empty($extUser['EXTERNAL_ID']))
                {
                    $externalUserId = (int)$extUser['EXTERNAL_ID'];
                    
                    // Восстанавливаем EXTERNAL_ID в сессию для последующих запросов через Bitrix API
                    $session->set('SMART_PERF_TESTING_EXTERNAL_USER_ID', $externalUserId);
                    
                    Logger::log('access_external_id_restored', [
                        'bitrix_user_id' => $bitrixUserId,
                        'external_id' => $externalUserId,
                    ], '/upload/smartperftesting/access_log.txt');
                    
                    self::$currentExternalId = $externalUserId;
                    return $externalUserId;
                }
            }
        }
        
        self::$currentExternalId = 0;
        return 0;
    }

    /**
     * Сбрасывает кэш EXTERNAL_USER_ID.
     * Используется при явном выходе пользователя из системы.
     *
     * @return void
     */
    public static function resetExternalUserId(): void
    {
        self::$currentExternalId = null;
    }

    /**
     * Проверяет, является ли текущий пользователь администратором модуля
     * Smart Performance Testing.
     *
     * Логика:
     * 0) Если портал-пользователь авторизован и является админом Bitrix → true.
     * 1) Берем EXTERNAL_USER_ID из сессии (пользователь уже идентифицирован через модуль).
     *    - Если авторизован и его EXTERNAL_ID входит в список админов модуля → true.
     *    - Если не авторизован, но EXTERNAL_ID в списке админов → true.
     * 2) В остальных случаях → false (обычный пользователь).
     *
     * Список EXTERNAL_ID администраторов хранится в опции модуля
     * smartperftesting: admin_external_ids (формат: "1,5,42").
     *
     * @return bool
     */
    public static function isAdmin(): bool
    {
        global $USER;

        // 0) Глобальные админы портала всегда считаются администраторами модуля
        if (is_object($USER) && $USER->IsAuthorized() && $USER->IsAdmin())
        {
            Logger::log(
                'access_global_admin',
                [
                    'stage' => 'global_admin',
                    'bitrix_user_id' => $USER->GetID(),
                ],
                '/upload/smartperftesting/access_log.txt'
            );

            return true;
        }

        // 1) Получаем EXTERNAL_USER_ID из сессии или восстанавливаем из БД через $USER
        $externalUserId = self::getExternalUserId();

        // Читаем список админов из настроек модуля
        $rawOption = (string)Option::get('smartperftesting', 'admin_external_ids', '');
        $ids = $rawOption !== '' ? preg_split('/[,\s]+/', $rawOption, -1, PREG_SPLIT_NO_EMPTY) : [];
        $adminExternalIds = !empty($ids) ? array_map('intval', $ids) : [];

        $isAdminByExternalId = $externalUserId > 0 && in_array($externalUserId, $adminExternalIds, true);

        Logger::log(
            'access_external_check',
            [
                'stage' => 'external_check',
                'external_user_id' => $externalUserId,
                'raw_option' => $rawOption,
                'parsed_admin_ids' => $adminExternalIds,
                'is_admin_by_external' => $isAdminByExternalId,
            ],
            '/upload/smartperftesting/access_log.txt'
        );

        return $isAdminByExternalId;
    }
}
