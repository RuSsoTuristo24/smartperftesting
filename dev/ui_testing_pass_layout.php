<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
{
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
}

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';

/** @var CMain $APPLICATION */

$APPLICATION->SetTitle('Песочница интерфейса прохождения теста');

$testId = isset($_GET['test_id']) ? (int)$_GET['test_id'] : 3;

?>

<style>
    /* Общие настройки только для песочницы, без изменения боевых стилей */
    .spt-main-inner.smart-test-sandbox-wrapper
    {
        font-size: 14px;
        line-height: 1.5;
    }

    .smart-test-sandbox-toolbar
    {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 16px;
        gap: 16px;
        flex-wrap: wrap;
    }

    .smart-test-sandbox-toolbar-main
    {
        min-width: 0;
    }

    .smart-test-sandbox-toolbar-title
    {
        font-size: 18px;
        font-weight: 600;
        margin-bottom: 4px;
    }

    .smart-test-sandbox-toolbar-note
    {
        font-size: 13px;
        color: #64748b;
    }

    .smart-test-sandbox-toolbar-controls
    {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .smart-test-sandbox-mode-btn
    {
        border-radius: 999px;
        border: 1px solid rgba(148, 163, 184, 0.7);
        padding: 4px 12px;
        font-size: 12px;
        background-color: #ffffff;
        color: #475569;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    }

    .smart-test-sandbox-mode-btn--active
    {
        background-color: #1d4ed8;
        color: #ffffff;
        border-color: #1d4ed8;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }

    .smart-test-sandbox-mode-label
    {
        font-size: 12px;
        color: #64748b;
        margin-right: 4px;
    }

    .smart-test-sandbox-test-id
    {
        font-size: 12px;
        color: #64748b;
    }

    /* Компактные режимы.
       Применяются только когда на корневом контейнере компонента есть классы smart-test--compact-soft / smart-test--compact-tight. */

    #smart-test-app.smart-test--compact-soft,
    #smart-test-app.smart-test--compact-tight
    {
        font-size: 14px;
        line-height: 1.45;
    }

    #smart-test-app.smart-test--compact-soft .card,
    #smart-test-app.smart-test--compact-tight .card
    {
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.45);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
    }

    #smart-test-app.smart-test--compact-soft .card-header,
    #smart-test-app.smart-test--compact-tight .card-header
    {
        padding-top: 10px;
        padding-bottom: 10px;
        padding-left: 18px;
        padding-right: 18px;
    }

    #smart-test-app.smart-test--compact-soft .card-header h4,
    #smart-test-app.smart-test--compact-tight .card-header h4
    {
        font-size: 16px;
        font-weight: 500;
    }

    #smart-test-app.smart-test--compact-soft .card-body,
    #smart-test-app.smart-test--compact-tight .card-body
    {
        padding-top: 16px;
        padding-bottom: 18px;
        padding-left: 18px;
        padding-right: 18px;
    }

    #smart-test-app.smart-test--compact-soft .question-progress-bar,
    #smart-test-app.smart-test--compact-tight .question-progress-bar
    {
        padding-top: 6px;
        padding-bottom: 6px;
        margin-bottom: 12px;
        border-bottom: 1px solid rgba(148, 163, 184, 0.35);
    }

    #smart-test-app.smart-test--compact-soft .progress-item,
    #smart-test-app.smart-test--compact-tight .progress-item
    {
        width: 34px;
        height: 34px;
        font-size: 13px;
        border-width: 1px;
        background-color: #f3f4ff;
    }

    #smart-test-app.smart-test--compact-soft #question-text h5,
    #smart-test-app.smart-test--compact-soft #question-text h3,
    #smart-test-app.smart-test--compact-tight #question-text h5,
    #smart-test-app.smart-test--compact-tight #question-text h3
    {
        font-size: 16px;
        margin-bottom: 10px;
    }

    #smart-test-app.smart-test--compact-soft #question-text p,
    #smart-test-app.smart-test--compact-tight #question-text p
    {
        margin-bottom: 8px;
        line-height: 1.45;
    }

    #smart-test-app.smart-test--compact-soft #question-text pre,
    #smart-test-app.smart-test--compact-tight #question-text pre
    {
        padding: 12px 14px;
        margin: 10px 0;
        font-size: 0.9em;
    }

    #smart-test-app.smart-test--compact-soft #question-options,
    #smart-test-app.smart-test--compact-tight #question-options
    {
        margin-top: 10px;
        margin-bottom: 10px;
    }

    #smart-test-app.smart-test--compact-soft #question-options textarea,
    #smart-test-app.smart-test--compact-tight #question-options textarea
    {
        font-size: 13px;
        padding: 8px 10px;
    }

    #smart-test-app.smart-test--compact-soft .smart-test-actions,
    #smart-test-app.smart-test--compact-tight .smart-test-actions
    {
        margin-top: 10px;
    }

    #smart-test-app.smart-test--compact-soft .smart-test-actions .ui-btn,
    #smart-test-app.smart-test--compact-tight .smart-test-actions .ui-btn
    {
        height: 32px;
        padding-left: 12px;
        padding-right: 12px;
        font-size: 13px;
    }

    #smart-test-app.smart-test--compact-soft .smart-test-actions-secondary,
    #smart-test-app.smart-test--compact-soft .smart-test-meta,
    #smart-test-app.smart-test--compact-soft #attempts-info,
    #smart-test-app.smart-test--compact-tight .smart-test-actions-secondary,
    #smart-test-app.smart-test--compact-tight .smart-test-meta,
    #smart-test-app.smart-test--compact-tight #attempts-info
    /* Более плотный режим: ещё меньше вертикальные отступы и высота кнопок */
    #smart-test-app.smart-test--compact-tight .card-header
    {
        padding-top: 8px;
        padding-bottom: 8px;
    }

    #smart-test-app.smart-test--compact-tight .card-body
    {
        padding-top: 12px;
        padding-bottom: 14px;
    }

    #smart-test-app.smart-test--compact-tight .question-progress-bar
    {
        margin-bottom: 8px;
    }

    #smart-test-app.smart-test--compact-tight #question-text p
    {
        margin-bottom: 6px;
    }

    #smart-test-app.smart-test--compact-tight .smart-test-actions
    {
        margin-top: 8px;
    }

    #smart-test-app.smart-test--compact-tight .smart-test-actions .ui-btn
    {
        height: 30px;
        padding-left: 10px;
        padding-right: 10px;
        font-size: 12px;
    }
    {
        font-size: 12px;
    }
</style>

<div class="spt-main-inner smart-test-sandbox-wrapper">
    <div class="smart-test-sandbox-toolbar">
        <div class="smart-test-sandbox-toolbar-main">
            <div class="smart-test-sandbox-toolbar-title">
                Песочница интерфейса прохождения теста
            </div>
            <div class="smart-test-sandbox-toolbar-note">
                Здесь рендерится реальный компонент <strong>smartperftesting:testing.pass</strong>.
                Можно переключать режимы отображения, не затрагивая боевые шаблоны.
            </div>
            <div class="smart-test-sandbox-test-id">
                Текущий <code>TEST_ID</code>: <strong><?= $testId ?></strong>
                (можно передать другой через <code>?test_id=</code> в URL)
            </div>
        </div>
        <div class="smart-test-sandbox-toolbar-controls">
            <span class="smart-test-sandbox-mode-label">Режим отображения:</span>
            <button type="button"
                    class="smart-test-sandbox-mode-btn smart-test-sandbox-mode-btn--active"
                    data-smart-test-mode="default">
                Текущий
            </button>
            <button type="button"
                    class="smart-test-sandbox-mode-btn"
                    data-smart-test-mode="compact-soft">
                Компактный A (мягкий)
            </button>
            <button type="button"
                    class="smart-test-sandbox-mode-btn"
                    data-smart-test-mode="compact-tight">
                Компактный B (плотный)
            </button>
        </div>
    </div>

    <?php
    $APPLICATION->IncludeComponent(
        'smartperftesting:testing.pass',
        '.default',
        [
            'TEST_ID' => $testId,
        ]
    );
    ?>
</div>

<script>
    (function () {
        var root = document.getElementById('smart-test-app');
        var buttons = document.querySelectorAll('[data-smart-test-mode]');

        if (!root || !buttons.length)
        {
            return;
        }

        function setMode(mode)
        {
            root.classList.remove('smart-test--compact-soft', 'smart-test--compact-tight');

            if (mode === 'compact-soft')
            {
                root.classList.add('smart-test--compact-soft');
            }
            else if (mode === 'compact-tight')
            {
                root.classList.add('smart-test--compact-tight');
            }

            buttons.forEach(function (btn) {
                if (btn.getAttribute('data-smart-test-mode') === mode)
                {
                    btn.classList.add('smart-test-sandbox-mode-btn--active');
                }
                else
                {
                    btn.classList.remove('smart-test-sandbox-mode-btn--active');
                }
            });
        }

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var mode = btn.getAttribute('data-smart-test-mode') || 'default';
                setMode(mode);
            });
        });

        setMode('default');
    })();
</script>

<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php';


