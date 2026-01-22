<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Extension;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Web\Json;

// Загружаем языковые файлы для шаблона (для PHP)
Loc::loadMessages(__FILE__);

// Загружаем языковые файлы для JavaScript
$jsMessages = $this->IncludeLangFile('', false, true);

Extension::load([
	'ui.buttons',
	'ui.buttons.icons',
	'ui.system.label',
	'ui.alerts',
	'ui.tilegrid',
	'ui.dialogs.messagebox',
]);

Asset::getInstance()->addCss($templateFolder . '/style.css');
Asset::getInstance()->addJs($templateFolder . '/script.js');

/** @var array $arResult */
$test = $arResult['TEST'];
$questions = $arResult['QUESTIONS'];
?>

<div class="ui-entity-editor-header-content-title-container" data-test-id="<?= $test['ID'] ?>">
    <h2 class="ui-entity-editor-header-title-text"><?= htmlspecialcharsbx($test['NAME']) ?></h2>
    <p class="ui-entity-editor-header-subtitle-text"><?= htmlspecialcharsbx($test['DESCRIPTION']) ?></p>
    <div class="ui-btn-group">
        <a href="/smartperftesting/"
           class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_BACK_TO_LIST') ?></span>
                            </span>
        </a>
        <a href="/smartperftesting/settings/?test_id=<?= $test['ID'] ?>"
           class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_SETTINGS') ?></span>
                            </span>
        </a>
        <a href="/smartperftesting/question/edit/?test_id=<?= $test['ID'] ?>"
           class="ui-btn --air --style-filled-success ui-btn-no-caps ui-btn-lg">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_ADD_QUESTION') ?></span>
                            </span>
        </a>
    </div>
</div>

<div class="ui-form-section ui-form-section-gap">
    <div class="ui-form-section-content">
        <?php if (empty($questions)): ?>
            <div class="ui-alert ui-alert-info ui-alert-icon-info">
                <span class="ui-alert-message">
                    <?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_NO_QUESTIONS') ?>
                </span>
            </div>
        <?php else: ?>
            <div id="questions-list" class="ui-tile-list">
                <?php foreach ($questions as $index => $question): ?>
                    <div class="ui-tile-box ui-tile-box-double ui-tile-box-border" data-question-id="<?= $question['ID'] ?>">
                        <div class="ui-tile-box-content">
                            <div class="ui-tile-box-inner">
                                <div class="ui-tile-box-header">
                                    <div class="ui-tile-box-counter">
                                        <div class="ui-system-label --size-md --style-tintedNoAccent">
                                            <div class="ui-system-label__inner">
                                                <div class="ui-system-label__value"><?= $index + 1 ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ui-tile-box-text-content">
                                        <span class="ui-tile-box-title">
                                            <span class="ui-tile-box-title-text"><?= htmlspecialcharsbx(current(explode("\n", $question['TEXT']))) ?></span>
                                            <span class="question-preview-trigger" data-question-id="<?= $question['ID'] ?>">
                                                <svg class="question-preview-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                                <div class="question-preview-tooltip">
                                                    <div class="question-preview-content"><?= nl2br(htmlspecialcharsbx($question['TEXT'])) ?></div>
                                                </div>
                                            </span>
                                        </span>
                                        <div class="ui-tile-box-subtitle">
                                            <span class="ui-label ui-label-light-blue ui-label-fill ui-label-sm question-type-label">
                                                <span class="ui-label-inner"><?= htmlspecialcharsbx($question['TYPE']) ?></span>
                                            </span>
                                            <?php if ($question['IMAGE_ID']): ?>
                                                <span class="ui-label ui-label-light ui-label-fill ui-label-sm">
                                                    <span class="ui-label-inner">
                                                        <?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_HAS_IMAGE') ?>
                                                    </span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="ui-tile-box-controls">
                                    <div class="ui-btn-group ui-btn-group-vertical">
                                        <button class="move-up ui-btn --air --style-outline ui-btn-no-caps --with-left-icon
                                        ui-btn-sm ui-btn-icon-angle-up ui-icon-set__scope ui-btn-collapsed"
                                                title="<?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_MOVE_UP') ?>">
                                            <div class="ui-btn-text"></div>
                                        </button>
                                        <button class="move-down ui-btn --air --style-outline ui-btn-no-caps --with-left-icon
                                        ui-btn-sm ui-btn-icon-angle-down ui-icon-set__scope ui-btn-collapsed"
                                                title="<?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_MOVE_DOWN') ?>">
                                            <div class="ui-btn-text"></div>
                                        </button>
                                    </div>
                                    <div class="ui-btn-group ml-2">
                                        <button class="toggle-required ui-btn --air ui-btn-no-caps ui-btn-sm --with-left-icon ui-btn-icon-lock ui-icon-set__scope <?= $question['IS_REQUIRED'] === 'Y' ? '--style-success' : '--style-outline' ?>"
                                                data-id="<?= $question['ID'] ?>"
                                                data-required="<?= $question['IS_REQUIRED'] === 'Y' ? 'Y' : 'N' ?>"
                                                title="<?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_TOGGLE_REQUIRED') ?>">
                                            <span class="ui-btn-text">
                                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_REQUIRED_BTN') ?></span>
                                            </span>
                                        </button>
                                        <a href="/smartperftesting/question/edit/?id=<?= $question['ID'] ?>"
                                           class="ui-btn --air --style-primary ui-btn-no-caps ui-btn-sm --with-left-icon ui-btn-icon-edit ui-icon-set__scope">
                                            <span class="ui-btn-text">
                                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_EDIT_QUESTION') ?></span>
                                            </span>
                                        </a>
                                        <button class="delete-question ui-btn --air --style-filled-alert ui-btn-no-caps ui-btn-sm --with-left-icon ui-btn-icon-remove ui-icon-set__scope"
                                                data-id="<?= $question['ID']; ?>">
                                            <span class="ui-btn-text">
                                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TESTING_EDIT_DELETE_QUESTION') ?></span>
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($jsMessages)): ?>
<script>
    BX.message(<?= Json::encode($jsMessages) ?>);
</script>
<?php endif; ?>
