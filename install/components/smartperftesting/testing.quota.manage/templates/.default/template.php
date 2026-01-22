<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Extension;
use Bitrix\Main\Page\Asset;

/** @var array $arResult */
/** @var array $arParams */
/** @var CMain $APPLICATION */

Loc::loadMessages(__FILE__);

// Загружаем UI расширения Bitrix
Extension::load("ui.bootstrap4");
Extension::load("ui.buttons");
Extension::load("ui.buttons.icons");
Extension::load("ui.forms");
Extension::load("ui.notification");

// Подключаем стили и скрипты компонента
$templateFolder = $this->GetFolder();
Asset::getInstance()->addJs($templateFolder . '/script.js');
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_MANAGE_TITLE') ?></h2>
        <a href="/smartperftesting/" class="ui-btn ui-btn-light-border ui-btn-sm ui-btn-icon-back"><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_BACK_TO_LIST') ?></a>
    </div>

    <!-- Фильтр по тесту -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="form-row align-items-center">
                <div class="col-auto">
                    <label for="test-filter"><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_FILTER_BY_TEST') ?></label>
                </div>
                <div class="col-md-4">
                    <select class="form-control" id="test-filter" onchange="QuotaManage.filterByTest(this.value)">
                        <option value="0"><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_ALL_TESTS') ?></option>
                        <?php foreach ($arResult['TESTS'] as $test): ?>
                            <option value="<?= $test['ID'] ?>" <?= $arResult['SELECTED_TEST_ID'] == $test['ID'] ? 'selected' : '' ?>>
                                <?= htmlspecialcharsbx($test['NAME']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <?php if (empty($arResult['QUOTA_DATA'])): ?>
        <div class="alert alert-warning">
            <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_NO_DATA') ?>
        </div>
    <?php else: ?>
        <!-- Массовые действия -->
        <div class="btn-group mb-3" role="group">
            <button class="ui-btn ui-btn-success" onclick="QuotaManage.resetSelected()">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET_SELECTED') ?>
            </button>
            <button class="ui-btn ui-btn-danger" onclick="QuotaManage.resetAll()">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET_ALL') ?>
            </button>
        </div>

        <!-- Таблица квот -->
        <div class="card">
            <div class="table-responsive">
                <table class="table table-striped" id="quota-table">
                    <thead>
                        <tr>
                            <th style="width: 40px;">
                                <input type="checkbox" id="select-all" onchange="QuotaManage.toggleSelectAll(this.checked)">
                            </th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_TEST') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_USER') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_EMAIL') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_ATTEMPTS_USED') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_MAX_ATTEMPTS') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_LAST_ATTEMPT') ?></th>
                            <th><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_TABLE_ACTIONS') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($arResult['QUOTA_DATA'] as $quota): ?>
                            <tr data-test-id="<?= $quota['TEST_ID'] ?>" data-user-id="<?= $quota['EXTERNAL_USER_ID'] ?>">
                                <td>
                                    <input type="checkbox" class="quota-checkbox" 
                                           data-test-id="<?= $quota['TEST_ID'] ?>" 
                                           data-user-id="<?= $quota['EXTERNAL_USER_ID'] ?>">
                                </td>
                                <td><?= htmlspecialcharsbx($quota['TEST_NAME']) ?></td>
                                <td>
                                    <?= htmlspecialcharsbx($quota['USER_LAST_NAME'] . ' ' . $quota['USER_NAME']) ?><br>
                                    <small class="text-muted">ID: <?= $quota['USER_EXTERNAL_ID'] ?></small>
                                </td>
                                <td><?= htmlspecialcharsbx($quota['USER_EMAIL']) ?></td>
                                <td>
                                    <span class="badge badge-<?= $quota['ATTEMPTS_USED'] >= $quota['TEST_MAX_ATTEMPTS'] && $quota['TEST_MAX_ATTEMPTS'] > 0 ? 'danger' : 'info' ?>">
                                        <?= $quota['ATTEMPTS_USED'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $quota['TEST_MAX_ATTEMPTS'] > 0 ? $quota['TEST_MAX_ATTEMPTS'] : Loc::getMessage('SMART_PERF_TESTING_QUOTA_UNLIMITED') ?>
                                </td>
                                <td>
                                    <?= $quota['LAST_ATTEMPT_DATE'] ? $quota['LAST_ATTEMPT_DATE']->format('d.m.Y H:i') : '-' ?>
                                </td>
                                <td>
                                    <button class="ui-btn ui-btn-xs ui-btn-light-border" 
                                            onclick="QuotaManage.resetSingle(<?= $quota['TEST_ID'] ?>, <?= $quota['EXTERNAL_USER_ID'] ?>)">
                                        <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET') ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
const QuotaManage = {
    componentName: '<?= $this->getComponent()->getName() ?>',
    signedParameters: '<?= $this->getComponent()->getSignedParameters() ?>',

    filterByTest: function(testId) {
        const url = new URL(window.location.href);
        if (testId > 0) {
            url.searchParams.set('test_id', testId);
        } else {
            url.searchParams.delete('test_id');
        }
        window.location.href = url.toString();
    },

    toggleSelectAll: function(checked) {
        document.querySelectorAll('.quota-checkbox').forEach(checkbox => {
            checkbox.checked = checked;
        });
    },

    getSelectedUserIds: function() {
        const checkboxes = document.querySelectorAll('.quota-checkbox:checked');
        const users = {};
        
        checkboxes.forEach(checkbox => {
            const testId = checkbox.dataset.testId;
            const userId = checkbox.dataset.userId;
            
            if (!users[testId]) {
                users[testId] = [];
            }
            users[testId].push(parseInt(userId));
        });
        
        return users;
    },

    resetSelected: function() {
        const users = this.getSelectedUserIds();
        
        if (Object.keys(users).length === 0) {
            BX.UI.Notification.Center.notify({
                content: '<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_NO_SELECTION') ?>',
                position: 'top-right'
            });
            return;
        }

        if (!confirm('<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_CONFIRM_RESET_SELECTED') ?>')) {
            return;
        }

        this.performReset(users);
    },

    resetAll: function() {
        const testId = document.getElementById('test-filter').value;
        
        if (!testId || testId === '0') {
            BX.UI.Notification.Center.notify({
                content: '<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_SELECT_TEST_FIRST') ?>',
                position: 'top-right'
            });
            return;
        }

        if (!confirm('<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_CONFIRM_RESET_ALL') ?>')) {
            return;
        }

        const users = {};
        users[testId] = []; // Пустой массив означает "все пользователи"
        
        this.performReset(users);
    },

    resetSingle: function(testId, userId) {
        if (!confirm('<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_CONFIRM_RESET_SINGLE') ?>')) {
            return;
        }

        const users = {};
        users[testId] = [userId];
        
        this.performReset(users);
    },

    performReset: function(users) {
        const promises = [];

        for (const [testId, userIds] of Object.entries(users)) {
            promises.push(
                BX.ajax.runComponentAction(this.componentName, 'resetQuota', {
                    mode: 'class',
                    data: {
                        testId: parseInt(testId),
                        userIds: userIds
                    },
                    signedParameters: this.signedParameters
                })
            );
        }

        Promise.all(promises)
            .then(responses => {
                let totalReset = 0;
                responses.forEach(response => {
                    if (response.status === 'success' && response.data) {
                        // Извлекаем количество из сообщения (примерный подход)
                        totalReset++;
                    }
                });

                BX.UI.Notification.Center.notify({
                    content: '<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET_SUCCESS') ?>',
                    position: 'top-right'
                });

                // Перезагружаем страницу
                setTimeout(() => window.location.reload(), 1000);
            })
            .catch(error => {
                console.error('Reset error:', error);
                BX.UI.Notification.Center.notify({
                    content: '<?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_RESET_ERROR') ?>',
                    position: 'top-right'
                });
            });
    }
};
</script>

<style>
.smartperftesting-quota-manage {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.smartperftesting-quota-manage .d-flex {
    flex-wrap: wrap;
    gap: 15px;
}

.smartperftesting-quota-manage .ui-title {
    flex: 1 1 auto;
}

.table-responsive {
    overflow-x: auto;
}

.badge {
    display: inline-block;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 12px;
}

.badge-info {
    background-color: #17a2b8;
    color: white;
}

.badge-danger {
    background-color: #dc3545;
    color: white;
}
</style>

