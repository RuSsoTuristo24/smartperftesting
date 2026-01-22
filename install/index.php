<?php
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\IO\File;
use Bitrix\Main\UserTable;

Loc::loadMessages(__FILE__);

class smartperftesting extends CModule
{
    public $MODULE_ID = 'smartperftesting';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;

    public function __construct()
    {
        $arModuleVersion = array();
        include(__DIR__ . '/version.php');

        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        $this->MODULE_NAME = Loc::getMessage("SMART_PERF_TESTING_MODULE_NAME");
        $this->MODULE_DESCRIPTION = Loc::getMessage("SMART_PERF_TESTING_MODULE_DESC");
        $this->PARTNER_NAME = Loc::getMessage("SMART_PERF_TESTING_PARTNER_NAME");
        $this->PARTNER_URI = "http://localhost";
    }

    public function DoInstall()
    {
        global $APPLICATION, $DB; // Добавляем $DB
        
        if ($this->isVersionD7())
        {
            $this->InstallDB();
            $this->createExternalUsersGroup();
            $this->InstallFiles();
            $this->InstallEvents();
            ModuleManager::registerModule($this->MODULE_ID);

            // Администраторы модуля по умолчанию (EXTERNAL_ID).
            // Гарантируем, что ID 1066848 будет добавлен в список admin_external_ids при установке.
            $currentAdmins = (string)Option::get($this->MODULE_ID, 'admin_external_ids', '');
            if ($currentAdmins === '')
            {
                Option::set($this->MODULE_ID, 'admin_external_ids', '1066848');
            }
            
            // Добавляем агент для очистки кодов авторизации
            CAgent::AddAgent(
                "\\SmartPerfTesting\\Infrastructure\\Agent\\AuthCodeCleanupAgent::cleanExpiredCodes();",
                $this->MODULE_ID,
                "N",
                3600, // каждый час
                "",
                "Y",
                (new DateTime())->add(DateInterval::createFromDateString('+1 hour'))->format($DB->DateFormatToPHP(CSite::GetDateFormat('FULL'))),
                "",
                1
            );

            // Добавляем агент для очистки rate limit записей
            CAgent::AddAgent(
                "\\SmartPerfTesting\\Infrastructure\\Agent\\RateLimitCleanupAgent::cleanExpiredRecords();",
                $this->MODULE_ID,
                "N",
                1800, // каждые 30 минут
                "",
                "Y",
                (new DateTime())->add(DateInterval::createFromDateString('+30 minutes'))->format($DB->DateFormatToPHP(CSite::GetDateFormat('FULL'))),
                "",
                2
            );
        }
        else
        {
            $APPLICATION->ThrowException('Ошибка версии Bitrix');
        }
        
        return true;
    }

    public function DoUninstall()
    {
        global $APPLICATION;
        
        $this->deleteExternalUsersGroup();
        $this->UnInstallFiles();
        $this->UnInstallEvents();
        $this->UnInstallDB();
        $this->CleanOptions();
        ModuleManager::unRegisterModule($this->MODULE_ID);

        // Удаляем агенты
        CAgent::RemoveAgent("\\SmartPerfTesting\\Infrastructure\\Agent\\AuthCodeCleanupAgent::cleanExpiredCodes();", $this->MODULE_ID);
        CAgent::RemoveAgent("\\SmartPerfTesting\\Infrastructure\\Agent\\RateLimitCleanupAgent::cleanExpiredRecords();", $this->MODULE_ID);
        
        return true;
    }
    
    public function CleanOptions()
    {
        // Очищаем версию схемы БД, чтобы при переустановке миграции выполнились заново
        \Bitrix\Main\Config\Option::delete($this->MODULE_ID, ['name' => '~database_schema_version']);
    }

    public function InstallDB()
    {
        global $DB, $APPLICATION;

        // Используем стандартный путь для локальных модулей или системных
        // getDocumentRoot() + /local/modules/ или /bitrix/modules/
        // Надежнее всего определить путь от __DIR__
        
        $installSqlPath = __DIR__ . '/db/' . $this->getConnectionType() . '/install.sql';

        if (File::isFileExists($installSqlPath))
        {
            $errors = $DB->runSQLBatch($installSqlPath);
            if ($errors !== false)
            {
                $APPLICATION->throwException(implode('', $errors));
                return false;
            }
        }

        return true;
    }

    public function UnInstallDB()
    {
        global $DB, $APPLICATION;

        $uninstallSqlPath = __DIR__ . '/db/' . $this->getConnectionType() . '/uninstall.sql';

        if (File::isFileExists($uninstallSqlPath))
        {
            $errors = $DB->runSQLBatch($uninstallSqlPath);
            if ($errors !== false)
            {
                $APPLICATION->throwException(implode('', $errors));
                return false;
            }
        }
        
        return true;
    }

    public function InstallEvents()
    {
        return true;
    }

    public function UnInstallEvents()
    {
        return true;
    }

    public function InstallFiles()
    {
        // Копируем компоненты
        CopyDirFiles(
            __DIR__ . "/components",
            Application::getDocumentRoot() . "/local/components",
            true,
            true
        );
        
        // Публичные страницы и ассеты теперь вызываются напрямую из модуля
        // Не требуется копирование
		
        // Копируем публичную часть модуля в корень сайта (/smartperftesting)
        CopyDirFiles(
            __DIR__ . "/public",
            Application::getDocumentRoot() . "/smartperftesting",
            true,
            true
        );

        // Копируем шаблон сайта smartperftesting в /local/templates
        CopyDirFiles(
            __DIR__ . "/templates",
            Application::getDocumentRoot() . "/local/templates",
            true,
            true
        );
        
        return true;
    }

    public function UnInstallFiles()
    {
        DeleteDirFilesEx("/local/components/smartperftesting");
        // Удаляем публичные страницы и ассеты модуля
        DeleteDirFilesEx("/smartperftesting");
        // Удаляем шаблон сайта smartperftesting
        DeleteDirFilesEx("/local/templates/smartperftesting");
        return true;
    }

    public function isVersionD7()
    {
        return CheckVersion(ModuleManager::getVersion('main'), '14.00.00');
    }

    private function getConnectionType(): string
    {
        return \Bitrix\Main\Application::getConnection()->getType();
    }

    /**
     * Создает группу пользователей для внешних пользователей тестирования.
     * Если группа уже существует, возвращает её ID.
     *
     * @return int ID созданной или существующей группы
     * @throws \Exception В случае ошибки создания группы
     */
    private function createExternalUsersGroup(): int
    {
        // Сначала пытаемся найти группу по STRING_ID
        $group = CGroup::GetList('ID', 'ASC', ['STRING_ID' => 'smartperftesting_external']);
        
        if ($group && ($groupRow = $group->Fetch()))
        {
            $groupId = (int)$groupRow['ID'];
            
            // Сохраняем ID группы в опциях модуля (на случай, если опция была удалена)
            Option::set($this->MODULE_ID, 'external_users_group_id', $groupId);
            
            return $groupId;
        }
        
        // Если не найдено по STRING_ID, пытаемся найти по NAME
        $group = CGroup::GetList('ID', 'ASC', ['NAME' => 'Внешние пользователи для тестирования']);
        
        if ($group && ($groupRow = $group->Fetch()))
        {
            $groupId = (int)$groupRow['ID'];
            
            // Сохраняем ID группы в опциях модуля
            Option::set($this->MODULE_ID, 'external_users_group_id', $groupId);
            
            return $groupId;
        }
        
        // Создаем новую группу
        $group = new CGroup();
        $groupId = $group->Add([
            'ACTIVE' => 'Y',
            'C_SORT' => 100,
            'NAME' => 'Внешние пользователи для тестирования',
            'DESCRIPTION' => 'Группа для теневых пользователей модуля Smart Performance Testing',
            'STRING_ID' => 'smartperftesting_external',
        ]);
        
        if (!$groupId)
        {
            throw new \Exception('Ошибка создания группы пользователей: ' . $group->LAST_ERROR);
        }
        
        // Сохраняем ID группы в опциях модуля
        Option::set($this->MODULE_ID, 'external_users_group_id', $groupId);
        
        return $groupId;
    }

    /**
     * Удаляет группу пользователей для внешних пользователей тестирования
     * и всех связанных с ней пользователей, созданных модулем.
     * 
     * Логика удаления:
     * - Пользователи с LOGIN, начинающимся с 'perf_course_' - удаляются (созданы модулем)
     * - Пользователи с XML_ID, начинающимся с 'EXT_', но без префикса в LOGIN - только очищается XML_ID
     *
     * @return void
     */
    private function deleteExternalUsersGroup(): void
    {
        $groupId = (int)Option::get($this->MODULE_ID, 'external_users_group_id', 0);
        
        // Ищем всех пользователей с XML_ID, начинающимся с 'EXT_'
        // Используем современный ORM Bitrix для запроса (синтаксис LIKE с %=)
        $usersResult = UserTable::getList([
            'filter' => [
                '%=XML_ID' => 'EXT_%'
            ],
            'select' => ['ID', 'LOGIN', 'XML_ID'],
            'order' => ['ID' => 'ASC']
        ]);
        
        while ($user = $usersResult->fetch())
        {
            $login = $user['LOGIN'] ?? '';
            $xmlId = $user['XML_ID'] ?? '';
            $userId = (int)$user['ID'];
            
            // Дополнительная проверка: убеждаемся, что XML_ID действительно начинается с 'EXT_' или 'ext_'
            if (stripos($xmlId, 'EXT_') !== 0)
            {
                continue; // Пропускаем, если фильтр сработал неправильно
            }
            
            // Проверяем логин пользователя
            if (strpos($login, 'perf_course_') === 0)
            {
                // Пользователь создан модулем (логин с префиксом) - удаляем его
                if (!CUser::Delete($userId))
                {
                    // Логируем ошибку, но продолжаем удаление остальных пользователей
                    // В production можно использовать Logger
                }
            }
            else
            {
                // У существующего пользователя (без префикса в логине) очищаем только XML_ID
                // Используем CUser::Update() вместо ORM, так как Bitrix требует использовать CUser класс
                $userObject = new CUser();
                if (!$userObject->Update($userId, ['XML_ID' => '']))
                {
                    // Ошибка обновления, но продолжаем обработку остальных пользователей
                    // Logger недоступен при удалении модуля, поэтому логирование опущено
                }
            }
        }
        
        // Удаляем группу
        if ($groupId > 0)
        {
            if (!CGroup::Delete($groupId))
            {
                // Логируем ошибку, но продолжаем
                // В production можно использовать Logger
            }
        }
        
        // Удаляем опцию
        Option::delete($this->MODULE_ID, ['name' => 'external_users_group_id']);
    }
}
