<?php
use Bitrix\Main\Localization\Loc;
if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();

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
\Bitrix\Main\Localization\Loc::loadMessages(__FILE__);

?>

<div class="smart-perf-testing-auth-page-wrapper">
    <?php
    $APPLICATION->IncludeComponent(
        "smartperftesting:auth_form",
        "",
        [],
        $component
    );
    ?>
</div>
