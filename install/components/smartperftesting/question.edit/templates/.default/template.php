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
]);

// Подключаем EasyMDE для редактора Markdown (из модуля)
Asset::getInstance()->addCss('/local/modules/smartperftesting/assets/easymde/easymde.min.css');
Asset::getInstance()->addJs('/local/modules/smartperftesting/assets/easymde/easymde.min.js');

// Подключаем стили и скрипты компонента
Asset::getInstance()->addCss($templateFolder . '/style.css');
Asset::getInstance()->addJs($templateFolder . '/script.js');

/** @var array $arResult */
$question = $arResult['QUESTION'];
$isEdit = $question['ID'] > 0;
$optionIndex = !empty($arResult['OPTIONS']) ? count($arResult['OPTIONS']) : 1;
?>

<div class="container mt-4">
    <div class="ui-entity-editor-header-content-title-container spt-mb-md">
        <h2 class="ui-entity-editor-header-title-text">
            <?= $isEdit
                ? Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_TITLE_EDIT')
                : Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_TITLE_CREATE')
            ?>
        </h2>
        <a href="/smartperftesting/edit/?test_id=<?= $arResult['TEST_ID'] ?>" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
            <span class="ui-btn-text">
                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_BACK_TO_LIST') ?></span>
            </span>
        </a>
        <div class="spt-required-checkbox-header">
            <label class="ui-ctl-label-ext spt-required-label">
                <input type="checkbox" class="ui-ctl-element" name="IS_REQUIRED" value="Y" form="question-form" <?= ($question['IS_REQUIRED'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                <span class="ui-ctl-label-text"><?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_IS_REQUIRED') ?></span>
            </label>
        </div>
    </div>

    <form id="question-form" method="post">
        <input type="hidden" name="ID" value="<?= $question['ID'] ?>">
        <input type="hidden" name="TEST_ID" value="<?= $arResult['TEST_ID'] ?>">
        <input type="hidden" name="SORT" value="<?= $question['SORT'] ?? 500 ?>">

        <!-- Текст вопроса -->
        <div class="card shadow-sm spt-card spt-mb-xl" id="question-text-block">
            <div class="card-body">
                <div class="ui-ctl ui-ctl-textbox ui-ctl-block">
                    <label for="question-text" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TEXT') ?>
                        <span class="text-danger">*</span>
                    </label>
                    <div class="ui-ctl-wrap">
                        <textarea class="ui-ctl-element" id="question-text" name="TEXT"><?= htmlspecialcharsbx($question['TEXT']) ?></textarea>
                        <small class="ui-ctl-label-text">
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TEXT_HINT') ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Тип вопроса -->
        <div class="card shadow-sm spt-card spt-mb-md">
            <div class="card-body">
                <div class="ui-ctl ui-ctl-after-icon ui-ctl-dropdown ui-ctl-block">
                    <label for="question-type" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TYPE') ?>
                        <span class="text-danger">*</span>
                    </label>
                    <div class="ui-ctl-after ui-ctl-icon-angle"></div>
                    <select class="ui-ctl-element" id="question-type" name="TYPE" required>
                        <option value="SINGLE" <?= $question['TYPE'] === 'SINGLE' ? 'selected' : '' ?>>
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TYPE_SINGLE') ?>
                        </option>
                        <option value="MULTI" <?= $question['TYPE'] === 'MULTI' ? 'selected' : '' ?>>
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TYPE_MULTI') ?>
                        </option>
                        <option value="FREE" <?= $question['TYPE'] === 'FREE' ? 'selected' : '' ?>>
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TYPE_FREE') ?>
                        </option>
                    </select>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_TYPE_HINT') ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Баллы (скрыто, всегда = 1) -->
        <input type="hidden" name="POINTS" value="1">

        <!-- Варианты ответов (для SINGLE и MULTI) -->
        <div id="options-container" class="ui-form-section card shadow-sm spt-card spt-mb-xl<?= in_array($question['TYPE'], ['SINGLE', 'MULTI']) ? '' : ' spt-hidden' ?>" 
             data-option-index="<?= $optionIndex ?>">
            <div class="card-body">
                <div class="ui-form-section-header">
                    <span class="ui-form-section-header-title">
                        <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTIONS') ?>
                    </span>
                </div>
                <div class="ui-form-section-content">
                    <div id="options-list">
                        <?php if (!empty($arResult['OPTIONS'])): ?>
                            <?php foreach ($arResult['OPTIONS'] as $index => $option): ?>
                                <div class="ui-ctl-row option-row mb-2">
                                    <div class="ui-ctl ui-ctl-textarea ui-ctl-md ui-ctl-block">
                                        <textarea class="ui-ctl-element" name="options[<?= $index ?>][TEXT]" 
                                                  placeholder="<?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_TEXT') ?>" 
                                                  required><?= htmlspecialcharsbx($option['TEXT']) ?></textarea>
                                    </div>
                                    <div class="option-controls-group">
                                        <div class="ui-ctl ui-ctl-checkbox ui-ctl-w50">
                                            <label class="ui-ctl-label-ext">
                                                <input type="checkbox" class="ui-ctl-element" name="options[<?= $index ?>][IS_CORRECT]" value="Y" <?= $option['IS_CORRECT'] === 'Y' ? 'checked' : '' ?>>
                                                <div class="ui-ctl-label-text">
                                                    <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_CORRECT') ?>
                                                </div>
                                            </label>
                                        </div>
                                        <div class="option-delete-button-wrap">
                                            <button type="button" class="ui-btn ui-btn-xs ui-btn-danger remove-option">
                                                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_DELETE') ?>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="ui-ctl-row option-row mb-2">
                                <div class="ui-ctl ui-ctl-textarea ui-ctl-md ui-ctl-block">
                                    <textarea class="ui-ctl-element" name="options[0][TEXT]" 
                                              placeholder="<?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_TEXT') ?>" 
                                              required></textarea>
                                </div>
                                <div class="option-controls-group">
                                    <div class="ui-ctl ui-ctl-checkbox ui-ctl-w50">
                                        <label class="ui-ctl-label-ext">
                                            <input type="checkbox" class="ui-ctl-element" name="options[0][IS_CORRECT]" value="Y">
                                            <div class="ui-ctl-label-text">
                                                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_CORRECT') ?>
                                            </div>
                                        </label>
                                    </div>
                                    <div class="option-delete-button-wrap">
                                        <button type="button" class="ui-btn ui-btn-xs ui-btn-danger remove-option">
                                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_DELETE') ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="ui-btn ui-btn-xs ui-btn-light-border mt-2" id="add-option">
                        <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_ADD') ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- Эталонный ответ (для FREE) -->
        <div id="reference-answer-container" class="card shadow-sm spt-card spt-mb-xl<?= $question['TYPE'] === 'FREE' ? '' : ' spt-hidden' ?>">
            <div class="card-body">
                <div class="ui-form-row">
                    <div class="ui-form-label">
                        <label for="reference-answer" class="ui-ctl-label-text">
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_REFERENCE_ANSWER') ?>
                        </label>
                    </div>
                    <div class="ui-form-field">
                        <div class="ui-ctl ui-ctl-textarea ui-ctl-block">
                            <textarea class="ui-ctl-element ui-ctl-full-width" id="reference-answer" name="REFERENCE_ANSWER" rows="4" 
                                      placeholder="<?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_REFERENCE_ANSWER_PLACEHOLDER') ?>"><?= htmlspecialcharsbx($question['REFERENCE_ANSWER']) ?></textarea>
                            <small class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_REFERENCE_ANSWER_HINT') ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Критерии проверки (для FREE) -->
        <div id="validation-rules-container" class="card shadow-sm spt-card spt-mb-xl<?= $question['TYPE'] === 'FREE' ? '' : ' spt-hidden' ?>">
            <div class="card-body">
                <div class="ui-form-row">
                    <div class="ui-form-label">
                        <label for="validation-rules" class="ui-ctl-label-text">
                            <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_VALIDATION_RULES') ?>
                        </label>
                    </div>
                    <div class="ui-form-field">
                        <div class="ui-ctl ui-ctl-textarea ui-ctl-block">
                            <textarea class="ui-ctl-element ui-ctl-full-width" id="validation-rules" name="VALIDATION_RULES" rows="4" 
                                      placeholder="<?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_VALIDATION_RULES_PLACEHOLDER') ?>"><?= htmlspecialcharsbx($question['VALIDATION_RULES']) ?></textarea>
                            <small class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_FIELD_VALIDATION_RULES_HINT') ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4">
            <button type="submit" class="ui-btn ui-btn-success">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_BTN_SAVE') ?>
            </button>
            <a href="/smartperftesting/edit/?test_id=<?= $arResult['TEST_ID'] ?>" class="ui-btn ui-btn-light-border">
                <?= Loc::getMessage('SMART_PERF_TESTING_QUESTION_EDIT_BTN_CANCEL') ?>
            </a>
        </div>
    </form>
</div>

<?php if (!empty($jsMessages)): ?>
<script>
    BX.message(<?= Json::encode($jsMessages) ?>);
</script>
<?php endif; ?>
