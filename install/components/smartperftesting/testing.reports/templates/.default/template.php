<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Extension;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Web\Json;

// Загружаем языковые файлы для шаблона (для PHP)
Loc::loadMessages(__FILE__);

// Загружаем языковые файлы для JavaScript
$jsMessages = $this->IncludeLangFile('', false, true);

Extension::load("ui.bootstrap4");
Extension::load("ui.buttons");
Extension::load("ui.buttons.icons");
Extension::load("ui.label");
Extension::load("ui.notification");

// Подключаем стили и скрипты компонента
$templateFolder = $this->GetFolder();
Asset::getInstance()->addCss($templateFolder . '/style.css');
Asset::getInstance()->addJs($templateFolder . '/script.js');

/** @var array $arResult */
?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TITLE') ?></h2>
        <a href="/smartperftesting/" class="ui-btn ui-btn-light-border ui-btn-sm ui-btn-icon-back"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_BACK_TO_TESTS') ?></a>
    </div>
    
    <!-- Фильтры -->
    <div class="card mb-4">
        <div class="card-header bg-light">
            <h5 class="mb-0"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FILTERS') ?></h5>
        </div>
        <div class="card-body">
            <form method="get" action="">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="test_id"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_TEST') ?></label>
                            <select name="test_id" id="test_id" class="form-control">
                                <option value=""><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_ALL_TESTS') ?></option>
                                <?php foreach ($arResult['TESTS'] as $test): ?>
                                    <option value="<?= $test['ID'] ?>" <?= ($arResult['FILTER']['test_id'] == $test['ID']) ? 'selected' : '' ?>>
                                        <?= htmlspecialcharsbx($test['NAME']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="status"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS') ?></label>
                            <select name="status" id="status" class="form-control">
                                <option value=""><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_ALL_STATUSES') ?></option>
                                <option value="COMPLETED" <?= ($arResult['FILTER']['status'] == 'COMPLETED') ? 'selected' : '' ?>><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_COMPLETED') ?></option>
                                <option value="FAILED" <?= ($arResult['FILTER']['status'] == 'FAILED') ? 'selected' : '' ?>><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_FAILED') ?></option>
                                <option value="IN_PROGRESS" <?= ($arResult['FILTER']['status'] == 'IN_PROGRESS') ? 'selected' : '' ?>><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_IN_PROGRESS') ?></option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="date_from"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_DATE_FROM') ?></label>
                            <input type="date" name="date_from" id="date_from" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['date_from'] ?? '') ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-2">
                        <div class="form-group">
                            <label for="date_to"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_DATE_TO') ?></label>
                            <input type="date" name="date_to" id="date_to" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['date_to'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                
                <div class="row mt-3">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="external_user_id"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_USER_ID') ?></label>
                            <input type="text" name="external_user_id" id="external_user_id" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['external_user_id'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="external_user_last_name"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_USER_LAST_NAME') ?></label>
                            <input type="text" name="external_user_last_name" id="external_user_last_name" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['external_user_last_name'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="external_user_name"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_USER_NAME') ?></label>
                            <input type="text" name="external_user_name" id="external_user_name" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['external_user_name'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="external_user_email"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_USER_EMAIL') ?></label>
                            <input type="email" name="external_user_email" id="external_user_email" class="form-control" value="<?= htmlspecialcharsbx($arResult['FILTER']['external_user_email'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="row mt-3">
                    <div class="col-md-12 text-right">
                        <button type="submit" class="ui-btn ui-btn-primary"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_BTN_APPLY_FILTERS') ?></button>
                    </div>
                </div>
                
                <div class="ui-ctl-row mt-3 filter-buttons-row">
                    <div class="col-md-12">
                        <a href="?" class="ui-btn ui-btn-xs ui-btn-light-border"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_BTN_RESET_FILTERS') ?></a>
                        <button type="button" class="ui-btn ui-btn-xs ui-btn-success" onclick="ReportsExport.exportToExcel()">
                            <?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_BTN_EXPORT_EXCEL') ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Таблица результатов -->
    <?php if (empty($arResult['ATTEMPTS'])): ?>
        <div class="alert alert-info">
            <?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_NO_RESULTS') ?>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                <strong><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_RESULTS_FOUND') ?> <?= count($arResult['ATTEMPTS']) ?></strong>
                <?php if ($arResult['IS_ADMIN']): ?>
                    <button class="ui-btn ui-btn-danger ui-btn-sm" onclick="ReportsExport.deleteSelected()">
                        <?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_DELETE_SELECTED') ?>
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <?php if ($arResult['IS_ADMIN']): ?>
                                    <th style="width: 40px;">
                                        <input type="checkbox" id="select-all-attempts" onchange="ReportsExport.toggleSelectAll(this.checked)">
                                    </th>
                                <?php endif; ?>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_ID') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_TEST') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_USER') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_EMAIL') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_IP') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_DATE_START') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_DATE_FINISH') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_DURATION') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_STATUS') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_SCORE') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_PERCENT') ?></th>
                                <th><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_TABLE_ANSWERS') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($arResult['ATTEMPTS'] as $attempt): ?>
                                <tr>
                                    <?php if ($arResult['IS_ADMIN']): ?>
                                        <td>
                                            <input type="checkbox" class="attempt-checkbox" value="<?= $attempt['ID'] ?>">
                                        </td>
                                    <?php endif; ?>
                                    <td><?= $attempt['ID'] ?></td>
                                    <td><?= htmlspecialcharsbx($attempt['TEST_NAME']) ?></td>
                                    <td>
                                        <?= htmlspecialcharsbx($attempt['EXTERNAL_USER_LAST_NAME'] . ' ' . $attempt['EXTERNAL_USER_NAME']) ?>
                                        <?php if ($attempt['EXTERNAL_USER_EXTERNAL_ID']): ?>
                                            <br><small class="text-muted">ID: <?= $attempt['EXTERNAL_USER_EXTERNAL_ID'] ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialcharsbx($attempt['EXTERNAL_USER_EMAIL']) ?></td>
                                    <td><small class="text-muted"><?= htmlspecialcharsbx($attempt['IP_ADDRESS'] ?? '-') ?></small></td>
                                    <td><?= $attempt['DATE_START_FORMATTED'] ?? '' ?></td>
                                    <td><?= $attempt['DATE_FINISH_FORMATTED'] ?? '-' ?></td>
                                    <td><strong><?= htmlspecialcharsbx($attempt['DURATION_FORMATTED'] ?? '-') ?></strong></td>
                                    <td>
                                        <?php
                                        $statusText = $attempt['STATUS'];
                                        $labelClass = 'ui-label-light';
                                        switch ($attempt['STATUS'])
                                        {
                                            case 'COMPLETED':
                                                $statusText = Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_COMPLETED');
                                                $labelClass = 'ui-label-success';
                                                break;
                                            case 'FAILED':
                                                $statusText = Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_FAILED');
                                                $labelClass = 'ui-label-danger';
                                                break;
                                            case 'IN_PROGRESS':
                                                $statusText = Loc::getMessage('SMART_PERF_TESTING_REPORTS_FIELD_STATUS_IN_PROGRESS');
                                                $labelClass = 'ui-label-warning';
                                                break;
                                        }
                                        ?>
                                        <span class="ui-label <?= $labelClass ?> ui-label-fill ui-label-sm">
                                            <span class="ui-label-inner"><?= $statusText ?></span>
                                        </span>
                                    </td>
                                    <td><?= $attempt['SCORE'] ?> / <?= $attempt['MAX_SCORE'] ?></td>
                                    <td>
                                        <strong class="<?= $attempt['PERCENT'] >= 70 ? 'text-success' : 'text-danger' ?>">
                                            <?= $attempt['PERCENT'] ?>%
                                        </strong>
                                    </td>
                                    <td>
                                        <button class="ui-btn ui-btn-xs ui-btn-light-border" onclick="ReportsExport.viewDetails(<?= $attempt['ID'] ?>)">
                                            <?= Loc::getMessage('SMART_PERF_TESTING_REPORTS_BTN_MORE') ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($jsMessages)): ?>
<script>
    BX.message(<?= Json::encode($jsMessages) ?>);
</script>
<?php endif; ?>
