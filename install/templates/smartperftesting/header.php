<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
{
    die();
}

use Bitrix\Main\Page\Asset;

?><!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title><?php $APPLICATION->ShowTitle(); ?></title>
    <?php
    $APPLICATION->ShowHead();

    CJSCore::Init(
        [
            'main',
            'ajax',
            'ui.bootstrap4',
            'ui.notification',
        ]
    );

    Asset::getInstance()->addCss('/local/templates/smartperftesting/styles.css');
    Asset::getInstance()->addJs('/local/templates/smartperftesting/script.js');
    ?>
</head>
<body>
<?php $APPLICATION->ShowPanel(); ?>

<div class="spt-layout">
    <main class="spt-main">
        <div class="spt-main-inner">


