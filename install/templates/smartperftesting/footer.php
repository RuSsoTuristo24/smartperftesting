<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
{
    die();
}

use Bitrix\Main\Loader;
use SmartPerfTesting\Internal\Access\AccessChecker;

// Проверяем, подключен ли модуль
$isAdmin = false;
if (Loader::includeModule('smartperftesting'))
{
    $isAdmin = AccessChecker::isAdmin();
}
?>
        </div>
    </main>

    <footer class="spt-footer">
        <div class="spt-footer-inner" style="border-top: 1px solid #e0e0e0; padding-top: 12px; margin-top: 20px;">
            <span class="spt-footer-text" style="font-size: 12px; color: #666;">
                Smart Performance Testing · Работает на «1С‑Битрикс»
                <?php if ($isAdmin): ?>
                    <span style="margin-left: 10px; color: #28a745;">[Администратор]</span>
                <?php else: ?>
                    <span style="margin-left: 10px; color: #6c757d;">[Пользователь]</span>
                <?php endif; ?>
            </span>
        </div>
    </footer>
</div>

</body>
</html>


