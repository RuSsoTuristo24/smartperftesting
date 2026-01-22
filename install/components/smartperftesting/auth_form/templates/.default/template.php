<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Extension;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Web\Json;

/** @var array $arParams */
/** @var array $arResult */
/** @global CMain $APPLICATION */
/** @global CUser $USER */
/** @global CDatabase $DB */
/** @var CBitrixComponentTemplate $this */
/** @var string $templateName */
/** @var string $templateFile */
/** @var string $templateFolder */
/** @var string $componentPath */
/** @var CBitrixComponent $component */

$this->setFrameMode(true);

// Загружаем языковые файлы для шаблона (для PHP)
Loc::loadMessages(__FILE__);

// Загружаем языковые файлы для JavaScript
$jsMessages = $this->IncludeLangFile('', false, true);

// Загружаем необходимые расширения Bitrix UI
Extension::load(['ui.buttons', 'ui.system.input', 'ui.system.typography']);

// Подключаем CSS и JS через Asset
Asset::getInstance()->addCss($templateFolder . '/style.css');
Asset::getInstance()->addJs($templateFolder . '/script.js');

// Подготавливаем данные компонента для передачи в JavaScript
$componentData = [
    'componentName' => $component->getName(),
    'signedParameters' => $this->getComponent()->getSignedParameters(),
    'messages' => $jsMessages,
    'isUserIdentified' => $arResult['IS_USER_IDENTIFIED'] ?? false,
    'externalUserId' => $arResult['EXTERNAL_USER_ID'] ?? 0,
    'manualInputRequired' => $arResult['MANUAL_INPUT_REQUIRED'] ?? false,
];

?>

<div class="smart-perf-testing-auth-form">
    <?php if ($arResult['IS_USER_IDENTIFIED']): ?>
        <div class="ui-text --md --align-center"><?= Loc::getMessage('SPT_AUTH_FORM_GREETING', ['#USER_NAME#' => $arResult['IDENTIFIED_USER_NAME']]) ?></div>
        <div class="ui-text --md --align-center"><a href="/smartperftesting/"><?= Loc::getMessage('SPT_AUTH_FORM_GO_TO_TESTS') ?></a></div>
        <button type="submit" class="ui-btn --air --style-filled-alert ui-btn-no-caps ui-btn-lg">
                <span class="ui-btn-text">
                    <span class="ui-btn-text-inner"><?= Loc::getMessage('SPT_AUTH_FORM_LOGOUT') ?></span>
                </span>
        </button>
    <?php else: ?>
        <div class="ui-headline --xl --align-center"><?= Loc::getMessage('SPT_AUTH_FORM_TITLE') ?></div>
        <div class="ui-text --md --align-center"><?= Loc::getMessage('SPT_AUTH_FORM_PROMPT') ?></div>
        <form class="spt-auth-form" method="post">
            <div class="ui-system-input --grey">
                <div class="ui-system-input-label"><?= Loc::getMessage('SPT_AUTH_FORM_EXTERNAL_ID_PLACEHOLDER') ?></div>
                <div class="ui-system-input-container">
                    <input class="ui-system-input-value" placeholder="" style="--placeholder-length: 0ch;" name="external_id" required>
                </div>
            </div>
            <button type="submit" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-lg">
                <span class="ui-btn-text">
                    <span class="ui-btn-text-inner"><?= Loc::getMessage('SPT_AUTH_FORM_LOGIN_BUTTON') ?></span>
                </span>
            </button>
        </form>

        <?php if ($arResult['ENABLE_TWO_FACTOR_AUTH']): ?>
            <div class="spt-2fa-section spt-hidden">
                <div class="ui-text --md --align-center"><?= Loc::getMessage('SPT_AUTH_FORM_2FA_PROMPT') ?></div>
                <form class="spt-2fa-form" method="post">
                    <input type="hidden" name="external_id">
                    <div class="ui-system-input --grey">
                        <div class="ui-system-input-label"><?= Loc::getMessage('SPT_AUTH_FORM_CODE_PLACEHOLDER') ?></div>
                        <div class="ui-system-input-container">
                            <input class="ui-system-input-value" placeholder="" style="--placeholder-length: 0ch;" name="auth_code" required>
                        </div>
                    </div>
                    <button type="submit" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-lg">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SPT_AUTH_FORM_CHECK_CODE_BUTTON') ?></span>
                        </span>
                    </button>
                    <button type="button" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-lg spt-generate-new-code-button">
                        <span class="ui-btn-text">
                            <span class="ui-btn-text-inner"><?= Loc::getMessage('SPT_AUTH_FORM_GENERATE_NEW_CODE_BUTTON') ?></span>
                        </span>
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <div class="spt-manual-register-section spt-hidden">
            <div class="ui-headline --lg --align-center"><?= Loc::getMessage('SPT_AUTH_FORM_REGISTER_TITLE') ?></div>
            <form class="spt-manual-register-form" method="post">
                <input type="hidden" name="external_id">
                <div class="ui-system-input --grey">
                    <div class="ui-system-input-label"><?= Loc::getMessage('SPT_AUTH_FORM_NAME_PLACEHOLDER') ?></div>
                    <div class="ui-system-input-container">
                        <input class="ui-system-input-value" placeholder="" style="--placeholder-length: 0ch;" name="name" required>
                    </div>
                </div>
                <div class="ui-system-input --grey">
                    <div class="ui-system-input-label"><?= Loc::getMessage('SPT_AUTH_FORM_LAST_NAME_PLACEHOLDER') ?></div>
                    <div class="ui-system-input-container">
                        <input class="ui-system-input-value" placeholder="" style="--placeholder-length: 0ch;" name="last_name" required>
                    </div>
                </div>
                <div class="ui-system-input --grey">
                    <div class="ui-system-input-label"><?= Loc::getMessage('SPT_AUTH_FORM_EMAIL_PLACEHOLDER') ?></div>
                    <div class="ui-system-input-container">
                        <input class="ui-system-input-value" placeholder="" style="--placeholder-length: 0ch;" name="email" required>
                    </div>
                </div>
                <button type="submit" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-lg">
                    <span class="ui-btn-text">
                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SPT_AUTH_FORM_REGISTER_BUTTON') ?></span>
                    </span>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($jsMessages) || !empty($componentData)): ?>
<script>
    // Передаем данные компонента для использования в script.js
    window.smartPerfTestingAuthFormComponent = <?= Json::encode($componentData) ?>;
    <?php if (!empty($jsMessages)): ?>
    // Передаем сообщения локализации в BX.message
    BX.message(<?= Json::encode($jsMessages) ?>);
    <?php endif; ?>
</script>
<?php endif; ?>
