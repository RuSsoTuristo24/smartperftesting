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

Extension::load('ui.buttons');
Extension::load('ui.buttons.icons');

Asset::getInstance()->addCss($templateFolder . '/style.css');
Asset::getInstance()->addJs($templateFolder . '/script.js');

// Подключаем файл с функцией getSmartPerfTestingUpdaterVersion
include_once($_SERVER['DOCUMENT_ROOT'] . '/local/modules/smartperftesting/module_updater.php');

/** @var array $arResult */
$test = $arResult['TEST'];
$isEdit = $arResult['IS_EDIT'];
?>

<div class="ui-entity-editor-header-content-title-container spt-mb-md">
    <h2 class="ui-entity-editor-header-title-text">
        <?= $isEdit
            ? Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_TITLE_EDIT')
            : Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_TITLE_CREATE')
        ?>
    </h2>
    <a href="/smartperftesting/" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
        <span class="ui-btn-text">
            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BACK_TO_LIST') ?></span>
        </span>
    </a>
</div>

<form id="test-form">
    <input type="hidden" name="ID" value="<?= $test['ID'] ?>">

    <!-- Название теста -->
    <div class="card shadow-sm spt-card spt-mb-xl" id="test-name-block">
        <div class="card-body">
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="test-name" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_NAME') ?>
                        <span class="text-danger">*</span>
                    </label>
                </div>
                <div class="ui-form-field">
                    <div class="ui-ctl ui-ctl-textbox ui-ctl-block">
                        <input type="text" class="ui-ctl-element ui-ctl-full-width" id="test-name" name="NAME" value="<?= htmlspecialcharsbx($test['NAME']) ?>" required>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Описание -->
    <div class="card shadow-sm spt-card spt-mb-xl" id="test-description-block">
        <div class="card-body">
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="test-description" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_DESCRIPTION') ?>
                    </label>
                </div>
                <div class="ui-form-field">
                    <div class="ui-ctl ui-ctl-textarea ui-ctl-block">
                        <textarea class="ui-ctl-element ui-ctl-full-width" id="test-description" name="DESCRIPTION" rows="3"><?= htmlspecialcharsbx($test['DESCRIPTION']) ?></textarea>
                        <small class="ui-ctl-label-text">
                            <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_DESCRIPTION_HINT') ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Основные настройки (Проходной балл, Длительность, Попытки, Комментарии AI) -->
    <div class="card shadow-sm spt-card spt-mb-xl">
        <div class="card-body">
            <!-- Проходной балл -->
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="passing-score" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_PASSING_SCORE') ?>
                        <span class="text-danger">*</span>
                    </label>
                </div>
                <div class="ui-form-field ui-form-field-50">
                    <div class="ui-ctl ui-ctl-textbox">
                        <input type="number" class="ui-ctl-element custom-number-input" id="passing-score" name="PASSING_SCORE" min="0" max="100" value="<?= $test['PASSING_SCORE'] ?>" required>
                    </div>
                </div>
            </div>

            <div class="ui-form-separator"></div>

            <!-- Длительность теста (минут) -->
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="test-duration" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_DURATION') ?>
                    </label>
                </div>
                <div class="ui-form-field ui-form-field-50">
                    <div class="ui-ctl ui-ctl-textbox">
                        <input type="number" class="ui-ctl-element custom-number-input" id="test-duration" name="DURATION" min="0" value="<?= $test['DURATION'] ?? 0 ?>">
                    </div>
                </div>
            </div>

            <!-- Поведение после истечения времени -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox"
                                   class="ui-ctl-element"
                                   id="allow-overdue-with-penalty"
                                   name="ALLOW_OVERDUE_WITH_PENALTY"
                                   value="Y"
                                   <?= ($test['ALLOW_OVERDUE_WITH_PENALTY'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOW_OVERDUE_WITH_PENALTY') ?>
                            </div>
                        </label>
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOW_OVERDUE_WITH_PENALTY_HINT') ?>
                    </small>
                </div>
            </div>

            <div class="ui-form-separator"></div>

            <!-- Количество возможных неправильных ответов -->
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="allowed-incorrect-attempts" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOWED_INCORRECT_ATTEMPTS') ?>
                    </label>
                </div>
                <div class="ui-form-field ui-form-field-50">
                    <div class="ui-ctl ui-ctl-textbox">
                        <input type="number" class="ui-ctl-element custom-number-input" id="allowed-incorrect-attempts" name="ALLOWED_INCORRECT_ATTEMPTS" min="0" value="<?= $test['ALLOWED_INCORRECT_ATTEMPTS'] ?? 3 ?>">
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_ALLOWED_INCORRECT_ATTEMPTS_HINT') ?>
                    </small>
                </div>
            </div>

            <!-- Безлимитные попытки для FREE-вопросов -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox"
                                   class="ui-ctl-element"
                                   id="unlimited-free-attempts"
                                   name="UNLIMITED_FREE_ATTEMPTS"
                                   value="Y"
                                   <?= ($test['UNLIMITED_FREE_ATTEMPTS'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_UNLIMITED_FREE_ATTEMPTS') ?>
                            </div>
                        </label>
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_UNLIMITED_FREE_ATTEMPTS_HINT') ?>
                    </small>
                </div>
            </div>

            <!-- Максимальное количество попыток прохождения теста -->
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="max-attempts" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_MAX_ATTEMPTS') ?>
                    </label>
                </div>
                <div class="ui-form-field ui-form-field-50">
                    <div class="ui-ctl ui-ctl-textbox">
                        <input type="number" class="ui-ctl-element custom-number-input" id="max-attempts" name="MAX_ATTEMPTS" min="0" value="<?= $test['MAX_ATTEMPTS'] ?? 0 ?>">
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_MAX_ATTEMPTS_HINT') ?>
                    </small>
                </div>
            </div>

            <div class="ui-form-separator"></div>

            <!-- Выводить комментарии AI -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox" class="ui-ctl-element" id="show-ai-comments" name="SHOW_AI_COMMENTS" value="Y" <?= $test['SHOW_AI_COMMENTS'] === 'N' ? '' : 'checked' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_SHOW_AI_COMMENTS') ?>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Выводить комментарии AI в результатах -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox" class="ui-ctl-element" id="show-ai-comments-in-results" name="SHOW_AI_COMMENTS_IN_RESULTS" value="Y" <?= $test['SHOW_AI_COMMENTS_IN_RESULTS'] === 'N' ? '' : 'checked' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_SHOW_AI_COMMENTS_IN_RESULTS') ?>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Показывать ответы пользователя в результатах -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox" class="ui-ctl-element" id="show-user-answers" name="SHOW_USER_ANSWERS" value="Y" <?= ($test['SHOW_USER_ANSWERS'] ?? 'Y') === 'N' ? '' : 'checked' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_SHOW_USER_ANSWERS') ?>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Сохранять комментарии AI для администратора -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox" class="ui-ctl-element" id="save-admin-ai-comment" name="SAVE_ADMIN_AI_COMMENT" value="Y" <?= ($test['SAVE_ADMIN_AI_COMMENT'] ?? 'N') === 'N' ? '' : 'checked' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_SAVE_ADMIN_AI_COMMENT') ?>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Случайные вопросы -->
    <div class="card shadow-sm spt-card spt-mb-xl">
        <div class="card-body">
            <div class="ui-form-section-header spt-mb-md">
                <span class="ui-form-section-header-title">
                    <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_RANDOM_QUESTIONS_SECTION') ?>
                </span>
            </div>

            <!-- Количество вопросов для показа -->
            <div class="ui-form-row">
                <div class="ui-form-label">
                    <label for="questions-limit" class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT') ?>
                    </label>
                </div>
                <div class="ui-form-field ui-form-field-50">
                    <div class="ui-ctl ui-ctl-textbox">
                        <input type="number" class="ui-ctl-element custom-number-input" id="questions-limit" name="QUESTIONS_LIMIT" min="0" value="<?= $test['QUESTIONS_LIMIT'] ?? 0 ?>">
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_QUESTIONS_LIMIT_HINT') ?>
                    </small>
                </div>
            </div>

            <div class="ui-form-separator"></div>

            <!-- Случайный порядок вопросов -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox"
                                   class="ui-ctl-element"
                                   id="randomize-questions"
                                   name="RANDOMIZE_QUESTIONS"
                                   value="Y"
                                   <?= ($test['RANDOMIZE_QUESTIONS'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS') ?>
                            </div>
                        </label>
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_QUESTIONS_HINT') ?>
                    </small>
                </div>
            </div>

            <!-- Случайный порядок вариантов ответа -->
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox"
                                   class="ui-ctl-element"
                                   id="randomize-options"
                                   name="RANDOMIZE_OPTIONS"
                                   value="Y"
                                   <?= ($test['RANDOMIZE_OPTIONS'] ?? 'N') === 'Y' ? 'checked' : '' ?>>
                            <div class="ui-ctl-label-text">
                                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS') ?>
                            </div>
                        </label>
                    </div>
                    <small class="ui-ctl-label-text">
                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_RANDOMIZE_OPTIONS_HINT') ?>
                    </small>
                </div>
            </div>
        </div>
    </div>

    <!-- Активность -->
    <div class="card shadow-sm spt-card spt-mb-xl">
        <div class="card-body">
            <div class="ui-form-row">
                <div class="ui-form-field-50">
                    <div class="ui-ctl ui-ctl-checkbox">
                        <label class="ui-ctl-label-ext">
                            <input type="checkbox" class="ui-ctl-element" id="test-active" name="ACTIVE" value="Y" <?= $test['ACTIVE'] === 'Y' ? 'checked' : '' ?>>
                                    <div class="ui-ctl-label-text">
                                        <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_FIELD_ACTIVE') ?>
                                    </div>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="ui-btn ui-btn-success">
            <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BTN_SAVE') ?>
        </button>
        <?php if ($isEdit): ?>
            <a href="/smartperftesting/edit/?test_id=<?= $test['ID'] ?>" class="ui-btn ui-btn-primary">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BTN_EDIT_QUESTIONS') ?>
            </a>
            <a href="/smartperftesting/quota/?test_id=<?= $test['ID'] ?>" class="ui-btn ui-btn-light-border">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BTN_MANAGE_QUOTA') ?>
            </a>
        <?php endif; ?>
        <a href="/smartperftesting/" class="ui-btn ui-btn-light-border">
            <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BTN_CANCEL') ?>
        </a>
        
        <?php if ($isEdit): ?>
            <button type="button" class="ui-btn ui-btn-danger float-right" onclick="TestEdit.deleteTest(<?= $test['ID'] ?>)">
                <?= Loc::getMessage('SMART_PERF_TESTING_TEST_EDIT_BTN_DELETE') ?>
            </button>
        <?php endif; ?>
    </div>
</form>

<?php if (!empty($jsMessages)): ?>
<script>
    BX.message(<?= Json::encode($jsMessages) ?>);
</script>
<?php endif; ?>