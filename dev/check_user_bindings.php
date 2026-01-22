<?php
/**
 * Скрипт для проверки привязок пользователей в БД
 */
require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;

Loader::includeModule('smartperftesting');

header('Content-Type: text/plain; charset=utf-8');

echo "=== ПРОВЕРКА ПРИВЯЗОК ПОЛЬЗОВАТЕЛЕЙ ===\n\n";

// 1. Таблица smart_perf_testing_external_user
echo "1. ТАБЛИЦА smart_perf_testing_external_user\n";
echo str_repeat('-', 80) . "\n";

$extUsers = \SmartPerfTesting\Internal\Model\ExternalUserTable::getList([
    'order' => ['ID' => 'ASC']
])->fetchAll();

if (empty($extUsers)) {
    echo "   Нет записей\n";
} else {
    printf("   %-5s | %-12s | %-15s | %-20s | %-20s\n",
        'ID', 'EXTERNAL_ID', 'BITRIX_USER_ID', 'NAME', 'LAST_NAME');
    echo "   " . str_repeat('-', 75) . "\n";

    foreach ($extUsers as $user) {
        printf("   %-5s | %-12s | %-15s | %-20s | %-20s\n",
            $user['ID'],
            $user['EXTERNAL_ID'],
            $user['BITRIX_USER_ID'] ?: 'NULL',
            mb_substr($user['NAME'], 0, 20),
            mb_substr($user['LAST_NAME'], 0, 20)
        );
    }
}

echo "\n";

// 2. Пользователи Bitrix с XML_ID начинающимся на EXT_
echo "2. ПОЛЬЗОВАТЕЛИ BITRIX С XML_ID = 'EXT_*' (Shadow Users)\n";
echo str_repeat('-', 80) . "\n";

$rsUsers = \CUser::GetList('ID', 'ASC', ['XML_ID' => 'EXT_%']);
$shadowUsers = [];
while ($user = $rsUsers->Fetch()) {
    $shadowUsers[] = $user;
}

if (empty($shadowUsers)) {
    echo "   Нет shadow users\n";
} else {
    printf("   %-5s | %-25s | %-30s | %-15s\n",
        'ID', 'LOGIN', 'NAME', 'XML_ID');
    echo "   " . str_repeat('-', 78) . "\n";

    foreach ($shadowUsers as $user) {
        printf("   %-5s | %-25s | %-30s | %-15s\n",
            $user['ID'],
            mb_substr($user['LOGIN'], 0, 25),
            mb_substr(trim($user['NAME'] . ' ' . $user['LAST_NAME']), 0, 30),
            $user['XML_ID']
        );
    }
}

echo "\n";

// 3. Группа внешних пользователей
$groupId = (int)Option::get('smartperftesting', 'external_users_group_id', 0);
echo "3. ГРУППА ВНЕШНИХ ПОЛЬЗОВАТЕЛЕЙ (ID={$groupId})\n";
echo str_repeat('-', 80) . "\n";

if ($groupId > 0) {
    $rsGroup = \CGroup::GetByID($groupId);
    if ($group = $rsGroup->Fetch()) {
        echo "   Название группы: {$group['NAME']}\n";

        // Пользователи в группе
        $rsGroupUsers = \CUser::GetList('ID', 'ASC', ['GROUPS_ID' => $groupId]);
        $groupUsers = [];
        while ($u = $rsGroupUsers->Fetch()) {
            $groupUsers[] = $u;
        }

        echo "   Пользователей в группе: " . count($groupUsers) . "\n\n";

        if (!empty($groupUsers)) {
            printf("   %-5s | %-25s | %-30s | %-15s\n",
                'ID', 'LOGIN', 'NAME', 'XML_ID');
            echo "   " . str_repeat('-', 78) . "\n";

            foreach ($groupUsers as $user) {
                printf("   %-5s | %-25s | %-30s | %-15s\n",
                    $user['ID'],
                    mb_substr($user['LOGIN'], 0, 25),
                    mb_substr(trim($user['NAME'] . ' ' . $user['LAST_NAME']), 0, 30),
                    $user['XML_ID'] ?: '-'
                );
            }
        }
    } else {
        echo "   Группа не найдена!\n";
    }
} else {
    echo "   Группа не настроена в опциях модуля\n";
}

echo "\n";

// 4. Настройки модуля
echo "4. НАСТРОЙКИ МОДУЛЯ smartperftesting\n";
echo str_repeat('-', 80) . "\n";

$adminIds = Option::get('smartperftesting', 'admin_external_ids', '');
$enable2FA = Option::get('smartperftesting', 'enable_two_factor_auth', 'N');

echo "   admin_external_ids: " . ($adminIds ?: '(не настроено)') . "\n";
echo "   external_users_group_id: " . ($groupId ?: '(не настроено)') . "\n";
echo "   enable_two_factor_auth: {$enable2FA}\n";

echo "\n";

// 5. Текущая сессия
echo "5. ТЕКУЩАЯ СЕССИЯ\n";
echo str_repeat('-', 80) . "\n";

global $USER;
$session = \Bitrix\Main\Application::getInstance()->getSession();

echo "   Bitrix \$USER->IsAuthorized(): " . ($USER->IsAuthorized() ? 'YES' : 'NO') . "\n";
if ($USER->IsAuthorized()) {
    echo "   Bitrix \$USER->GetID(): " . $USER->GetID() . "\n";
    echo "   Bitrix \$USER->IsAdmin(): " . ($USER->IsAdmin() ? 'YES' : 'NO') . "\n";
    echo "   Bitrix \$USER->GetLogin(): " . $USER->GetLogin() . "\n";
}

$extId = $session->get('SMART_PERF_TESTING_EXTERNAL_USER_ID');
$explicitLogout = $session->get('SMART_PERF_TESTING_EXPLICIT_LOGOUT');

echo "   Session EXTERNAL_USER_ID: " . ($extId ?: '(не установлен)') . "\n";
echo "   Session EXPLICIT_LOGOUT: " . ($explicitLogout ? 'YES' : 'NO') . "\n";

echo "\n=== КОНЕЦ ОТЧЁТА ===\n";
