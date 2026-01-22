# Localization (components)

## Lang file structure
```
install/components/<namespace>/<component>/
??? lang/ru/
?   ??? class.php
?   ??? .parameters.php
?   ??? ajax.php (optional)
??? templates/.default/
    ??? lang/ru/
        ??? template.php
```

## PHP
- `Loc::getMessage('CODE')`

## JavaScript
- Messages must be loaded before `script.js`.
- Use `BX.message('CODE')`.

Minimal example:
```php
<?php
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Page\Asset;

Loc::loadMessages(__FILE__);
$jsMessages = $this->IncludeLangFile('', false, true);

if (is_array($jsMessages)) {
    ?>
    <script>BX.message(<?= \Bitrix\Main\Web\Json::encode($jsMessages) ?>);</script>
    <?php
}

Asset::getInstance()->addJs($this->GetFolder() . '/script.js');
```

Updated: 2026-01-22
