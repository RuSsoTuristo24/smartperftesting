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

Extension::load(
        [
            'ui.alerts',
            'ui.buttons',
            'ui.notification',
            'ui.bootstrap4',
            'ui.system.typography',
        ]
);

CJSCore::Init(['ui.common']);

Asset::getInstance()->addJs($templateFolder . '/script.js');
Asset::getInstance()->addCss($templateFolder . '/style.css');

/** @var array $arResult */
?>

<div id="smart-test-list-app">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="ui-title-1"><?= Loc::getMessage('SMART_PERF_TESTING_LIST_TITLE') ?></div>
        <div class="profile-block d-flex flex-column align-items-end">
            <div>
            <?php if ($arResult['IS_USER_IDENTIFIED']): ?>
                <?php if (!empty($arResult['IDENTIFIED_USER_NAME'])): ?>
                    <span class="ui-text --md --accent">
                            <?= htmlspecialcharsbx($arResult['IDENTIFIED_USER_NAME']) ?>
                    </span>
                <?php endif; ?>
                <a href="/smartperftesting/auth/?logout=Y" class="ui-btn --air --style-filled-alert ui-btn-no-caps ui-btn-xs">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_LOGIN_AGAIN') ?></span>
                        </span>
                </a>
            <?php endif; ?>
            </div>
            <div>
            <?php if ($arResult['IS_ADMIN']): ?>
                <a href="/smartperftesting/reports/" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-md">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_REPORTS') ?></span>
                        </span>
                </a>
                <a href="/smartperftesting/quota/" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-md">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_MANAGE') ?></span>
                        </span>
                </a>
                <a href="/smartperftesting/settings/" class="ui-btn --air --style-filled-success ui-btn-no-caps ui-btn-md">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_CREATE_TEST') ?></span>
                        </span>
                </a>
            <?php endif; ?>
				<?php if (!$arResult['IS_ADMIN']): ?>
                    <a href="/smartperftesting/reports/" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-md">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_MY_RESULTS') ?></span>
                        </span>
                    </a>
				<?php endif; ?>
            </div>
        </div>
    </div>

    <div id="test-list-wrapper">
        <?php if (empty($arResult['TESTS'])): ?>
            <div class="ui-alert ui-alert-info ui-alert-icon-info">
                <span class="ui-alert-message"><?= Loc::getMessage('SMART_PERF_TESTING_NO_TESTS') ?></span>
            </div>
        <?php else: ?>
            <div class="test-list row">
                <?php foreach ($arResult['TESTS'] as $test): ?>
                    <div class="col-12 col-sm-6 col-lg-4">
                        <div class="ui-box border ui-box-rounded shadow-sm h-100 d-flex flex-column rounded-lg">
                            <div class="ui-box-content flex-grow-1 p-3">
                                <div class="ui-box-header">
                                    <span class="ui-title-4"><?= htmlspecialcharsbx($test['NAME']) ?></span>
                                </div>
                                <div class="ui-box-body">
                                    <p class="ui-text"><?= htmlspecialcharsbx($test['DESCRIPTION']) ?></p>
                                    <p class="ui-text">
                                        <?= Loc::getMessage('SMART_PERF_TESTING_PASSING_SCORE') ?>: <span class="ui-text --accent"><?= (int)$test['PASSING_SCORE'] ?>%</span>
                                    </p>
                                    <?php if (isset($test['QUESTIONS_TO_SHOW']) && $test['QUESTIONS_TO_SHOW'] > 0): ?>
                                        <p class="ui-text">
                                            Количество вопросов: <span class="ui-text --accent"><?= (int)$test['QUESTIONS_TO_SHOW'] ?></span>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($test['DURATION'] > 0): ?>
                                        <p class="ui-text">
                                            <?= Loc::getMessage('SMART_PERF_TESTING_DURATION') ?>: <span class="ui-text --accent"><?= (int)$test['DURATION'] ?> <?= Loc::getMessage('SMART_PERF_TESTING_DURATION_MINUTES') ?></span>
                                        </p>
                                    <?php endif; ?>

                                    <?php if ($arResult['IS_USER_IDENTIFIED'] && isset($test['USER_STATUS'])): ?>
                                        <p class="ui-text mb-0">
                                            <?= Loc::getMessage('SMART_PERF_TESTING_STATUS') ?>: <span class="ui-text --accent <?= ($test['USER_STATUS'] === 'PASSED') ? '--success' : '--danger' ?>">
                                                <?php if ($test['USER_STATUS'] === 'PASSED'): ?>
                                                    <?= Loc::getMessage('SMART_PERF_TESTING_STATUS_PASSED') ?>
                                                <?php else: ?>
                                                    <?= Loc::getMessage('SMART_PERF_TESTING_STATUS_NOT_PASSED') ?>
                                                <?php endif; ?>
                                            </span>
                                            <?php if ($test['USER_STATUS'] !== null && isset($test['MAX_USER_SCORE']) && isset($test['MAX_POSSIBLE_SCORE']) && $test['MAX_POSSIBLE_SCORE'] > 0): ?>
                                                <?php
                                                $maxScore = (int)$test['MAX_USER_SCORE'];
                                                $maxPossibleScore = (int)$test['MAX_POSSIBLE_SCORE'];
                                                $percent = round(($maxScore / $maxPossibleScore) * 100);
                                                ?>
                                                <span class="ui-text --accent"><?= $maxScore ?> из <?= $maxPossibleScore ?> (<?= $percent ?>%)</span>
                                            <?php endif; ?>
                                        </p>
                                        
                                        <?php if (isset($test['QUOTA_MAX_ATTEMPTS']) && $test['QUOTA_MAX_ATTEMPTS'] > 0): ?>
                                            <p class="ui-text">
                                                <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_ATTEMPTS_INFO') ?>: 
                                                <strong class="text-<?= $test['QUOTA_CAN_START'] ? 'info' : 'danger' ?>">
                                                    <?= $test['QUOTA_ATTEMPTS_USED'] ?> <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_OF') ?> <?= $test['QUOTA_MAX_ATTEMPTS'] ?>
                                                </strong>
                                            </p>
                                            <?php if (!$test['QUOTA_CAN_START'] && $test['QUOTA_ATTEMPTS_USED'] >= $test['QUOTA_MAX_ATTEMPTS']): ?>
                                                <p class="ui-text text-danger small">
                                                    <?= Loc::getMessage('SMART_PERF_TESTING_QUOTA_CONTACT_ADMIN') ?>
                                                </p>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="ui-box-footer p-3">
                                <?php 
                                $isDisabled = $arResult['IS_USER_IDENTIFIED'] && isset($test['QUOTA_CAN_START']) && !$test['QUOTA_CAN_START'];
                                ?>
                                <a href="/smartperftesting/pass/?test_id=<?= $test['ID'] ?>"
                                   class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-lg <?= $isDisabled ? 'disabled' : '' ?>">
                                    <span class="ui-btn-text">
                                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_START_TEST') ?></span>
                                    </span>
                                </a>
                                <?php if ($arResult['IS_ADMIN']): ?>
                                    <div class="ui-btn-group ui-btn-group-block mt-2">
                                        <a href="/smartperftesting/settings/?test_id=<?= $test['ID'] ?>" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-xs">
                                            <span class="ui-btn-text">
                                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_SETTINGS') ?></span>
                                            </span>
                                        </a>
                                        <a href="/smartperftesting/edit/?test_id=<?= $test['ID'] ?>" class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-xs">
                                            <span class="ui-btn-text">
                                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_PERF_TESTING_QUESTIONS') ?></span>
                                            </span>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    BX.message(<?= Json::encode($jsMessages) ?>);
</script>
