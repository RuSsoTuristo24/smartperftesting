<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Extension;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\Json;

// Загружаем языковые файлы для шаблона (для PHP)
Loc::loadMessages(__FILE__);

// CJSCore::Init() должен быть вызван в class.php

Extension::load([
	"ui.bootstrap4",
	"ui.notification",
	"ui.buttons",
	"ui.buttons.icons",
	"ui.alerts",
	"ui.countdown",
    "ui.system.label",
    "ui.system.typography"
]);

// Подключаем Prism.js для подсветки синтаксиса кода (из модуля)
Asset::getInstance()->addCss('/local/modules/smartperftesting/assets/prism/prism.min.css');
Asset::getInstance()->addJs('/local/modules/smartperftesting/assets/prism/prism.min.js');
Asset::getInstance()->addJs('/local/modules/smartperftesting/assets/prism/prism-markup-templating.min.js'); // Зависимость для PHP
Asset::getInstance()->addJs('/local/modules/smartperftesting/assets/prism/prism-php.min.js');
Asset::getInstance()->addJs('/local/modules/smartperftesting/assets/prism/prism-sql.min.js');

// Подключаем стили компонента
$componentPath = $this->GetFolder();
Asset::getInstance()->addCss($componentPath . '/style.css?v=' . time());

// Загружаем языковые сообщения для JS ПЕРЕД подключением script.js
if ($arResult['IS_RESULTS_MODE'] !== 'Y')
{
    // Загружаем lang-файл шаблона
    $this->IncludeLangFile('', false, true);
    
    // Получаем фразы из lang-файла шаблона
    $langFile = $this->GetFolder() . '/lang/' . LANGUAGE_ID . '/template.php';
    $jsMessages = [];
    
    if (file_exists($_SERVER['DOCUMENT_ROOT'] . $langFile))
    {
        // Временно сохраняем текущий $MESS
        global $MESS;
        $oldMess = isset($MESS) ? $MESS : [];
        
        // Подключаем lang-файл шаблона
        include $_SERVER['DOCUMENT_ROOT'] . $langFile;
        
        // Получаем все фразы из $MESS, которые начинаются с нужных префиксов
        $jsPrefixes = [
            'SMART_TEST_',
            'SMART_PERF_TESTING_',
        ];
        
        if (isset($MESS) && is_array($MESS))
        {
            foreach ($MESS as $key => $value)
            {
                foreach ($jsPrefixes as $prefix)
                {
                    if (strpos($key, $prefix) === 0)
                    {
                        $jsMessages[$key] = $value;
                        break;
                    }
                }
            }
        }
        
        // Восстанавливаем старый $MESS
        $MESS = $oldMess;
    }
    
    // Передаем фразы в BX.message() - выводим inline скрипт сразу после подключения библиотек
    if (!empty($jsMessages))
    {
        ?>
        <script>
            (function() {
                var messages = <?= Json::encode($jsMessages) ?>;
                // Ждем загрузки BX из core.js
                if (typeof BX !== 'undefined' && typeof BX.message === 'function') {
                    // BX уже загружен, загружаем фразы сразу
                    BX.message(messages);
                } else {
                    // BX еще не загружен, ждем его загрузки
                    if (typeof BX !== 'undefined' && typeof BX.ready === 'function') {
                        BX.ready(function() {
                            BX.message(messages);
                        });
                    } else {
                        // BX вообще не загружен, создаем временное хранилище
                        window.BX = window.BX || {};
                        window.BX.message = window.BX.message || function(msg) {
                            if (typeof msg === 'object') {
                                for (var key in msg) {
                                    if (msg.hasOwnProperty(key)) {
                                        window.BX.message[key] = msg[key];
                                    }
                                }
                            } else if (typeof msg === 'string') {
                                return window.BX.message[msg] || '';
                            }
                        };
                        // Инициализируем как объект для хранения фраз
                        for (var key in messages) {
                            if (messages.hasOwnProperty(key)) {
                                window.BX.message[key] = messages[key];
                            }
                        }
                    }
                }
            })();
        </script>
        <?php
    }
    
    Asset::getInstance()->addJs($componentPath . '/script.js?v=' . time()); // Загружаем script.js только в режиме прохождения теста
}

/** @var array $arResult */
?>
<div id="smart-test-app" 
     data-test-id="<?= $arResult['TEST']['ID'] ?? 0 ?>" 
     data-check-mode="<?= htmlspecialcharsbx($arResult['CHECK_MODE'] ?? '') ?>"
     data-external-user-id="<?= (int)($arResult['EXTERNAL_USER_ID'] ?? 0) ?>"
     data-active-attempt-id="<?= (int)($arResult['ACTIVE_ATTEMPTS'][0]['ID'] ?? 0) ?>"
     data-is-admin="<?= $arResult['IS_ADMIN'] ? 'true' : 'false' ?>"
     data-show-ai-comments="<?= $arResult['TEST']['SHOW_AI_COMMENTS'] ?? 'N' ?>"
     data-show-ai-comments-in-results="<?= $arResult['TEST']['SHOW_AI_COMMENTS_IN_RESULTS'] ?? 'N' ?>"
     data-quota-exceeded="<?= !empty($arResult['QUOTA_EXCEEDED']) ? 'true' : 'false' ?>"
     >
    <div class="">
        <div class="d-flex justify-content-between align-items-center mb-3 spt-border-bottom">
            <?php if ($arResult['IS_RESULTS_MODE'] === 'Y'): ?>
                <span class="ui-title-1"><?= Loc::getMessage('SMART_TEST_MY_RESULTS_TITLE') ?></span>
            <?php else: ?>
                <span class="ui-title-1"><?= htmlspecialcharsbx($arResult['TEST']['NAME'] ?? Loc::getMessage('SMART_PERF_TESTING_TEST_NOT_FOUND')) ?></span>
                <div class="d-flex align-items-center">
                    <div id="timer-display" class="timer-display">--:--</div>
                </div>
            <?php endif; ?>
        </div>
        <div class="">

            <?php if ($arResult['IS_RESULTS_MODE'] === 'Y'): // Рендерим только для режима результатов ?>
                <?php if ($arResult['USER_NOT_IDENTIFIED'] ?? false): ?>
                    <div class="ui-alert ui-alert-danger ui-alert-icon-info">
                        <span class="ui-alert-message"><?= Loc::getMessage('SMART_PERF_TESTING_ACCESS_DENIED_AUTH_REQUIRED') ?></span>
                        <a href="/smartperftesting/" class="ui-btn ui-btn-primary ui-btn-sm mt-3"><?= Loc::getMessage('SMART_TEST_BACK_TO_TEST_LIST') ?></a>
                    </div>
                <?php elseif (empty($arResult['USER_ATTEMPTS'])): ?>
                    <div class="ui-alert ui-alert-info ui-alert-icon-info">
                        <span class="ui-alert-message"><?= Loc::getMessage('SMART_TEST_NO_ATTEMPTS') ?></span>
                        <a href="/smartperftesting/" class="ui-btn ui-btn-primary ui-btn-sm mt-3"><?= Loc::getMessage('SMART_TEST_BACK_TO_TEST_LIST') ?></a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead>
                                <tr>
                                    <th><?= Loc::getMessage('SMART_TEST_ATTEMPT_ID') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_TEST_NAME') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_STATUS') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_SCORE') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_MAX_SCORE') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_DATE_START') ?></th>
                                    <th><?= Loc::getMessage('SMART_TEST_DATE_END') ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($arResult['USER_ATTEMPTS'] as $attempt): ?>
                                    <tr>
                                        <td><?= $attempt['ID'] ?></td>
                                        <td><?= $attempt['TEST_NAME'] ?></td>
                                        <td>
                                            <?php if ($attempt['IS_COMPLETED']): ?>
                                                <span class="badge badge-success"><?= Loc::getMessage('SMART_TEST_STATUS_COMPLETED') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-danger"><?= Loc::getMessage('SMART_TEST_STATUS_FAILED') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $attempt['SCORE'] ?></td>
                                        <td><?= $attempt['MAX_SCORE'] ?></td>
                                        <td><?= $attempt['DATE_START'] ?></td>
                                        <td><?= $attempt['DATE_END'] ?></td>
                                        <td>
                                            <a href="/smartperftesting/pass/?test_id=<?= $attempt['TEST_ID'] ?>&attempt_id=<?= $attempt['ID'] ?>" class="ui-btn ui-btn-link ui-btn-xs">
                                                Посмотреть детали
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4 text-center">
                        <a href="/smartperftesting/" class="ui-btn ui-btn-primary">
                            <?= Loc::getMessage('SMART_TEST_BACK_TO_TEST_LIST') ?>
                        </a>
                    </div>
                <?php endif; ?>

            <?php else: // Текущий режим прохождения теста ?>

                <!-- Стартовый экран -->
                <div id="test-start-screen">
                    <?php if (!empty($arResult['QUOTA_EXCEEDED'])): ?>
                        <div class="ui-alert ui-alert-danger">
                            <span class="ui-alert-message">
                                <strong><?= Loc::getMessage('SMART_TEST_QUOTA_EXCEEDED_TITLE') ?></strong><br>
                                <?= Loc::getMessage('SMART_TEST_QUOTA_EXCEEDED_MESSAGE') ?>
                            </span>
                        </div>
                        <a href="/smartperftesting/"
                           class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_BACK_TO_LIST') ?></span>
                            </span>
                        </a>
                    <?php else: ?>
                        <div class="ui-alert ui-alert-default">
                            <span class="ui-alert-message">
                                Готовы начать? Время пойдет после нажатия кнопки.
                            <?php if (($arResult['TEST']['DURATION'] ?? 0) > 0): ?>
                                <br>Длительность теста: <strong><?= $arResult['TEST']['DURATION'] ?> минут</strong>.
							<?php endif; ?>
                            </span>
                        </div>
                        <button
                                class="ui-btn --air --style-filled-success ui-btn-no-caps ui-btn-lg <?= !empty($arResult['QUOTA_EXCEEDED']) ? '--disabled' : '' ?>"
                                onclick="SmartTest.start()"
                        >
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_START_TEST') ?></span>
                            </span>
                        </button>
                        <a href="/smartperftesting/"
                           class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_BACK_TO_LIST') ?></span>
                            </span>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Экран вопроса -->
                <div id="test-question-screen" class="spt-hidden">
                    <!-- Прогрессбар с номерами вопросов -->
                    <div id="question-progress-bar" class="question-progress-bar mb-4"></div>
                    
                    <div id="question-text" class="ui-text --md"></div>
                    
                    <div id="question-options" class="mb-4">
                        <!-- Сюда рендерим варианты ответов -->
                    </div>
                    
                    <!-- Блок обратной связи для режима instant -->
                    <div id="instant-feedback" class="spt-hidden"></div>
                    
                    <div class="mt-3 d-flex justify-content-between align-items-center">
                        <div>
                            <?php if (($arResult['CHECK_MODE'] ?? '') === 'instant'): ?>
                                <button id="check-answer-btn" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-md" onclick="SmartTest.checkAnswerInstant()">
                                    <span class="ui-btn-text">
                                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_CHECK_ANSWER') ?></span>
                                    </span>
                                </button>
                                <button id="next-question-btn" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-md" onclick="SmartTest.moveToNextAvailableQuestion()">
                                    <span class="ui-btn-text">
                                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_NEXT_QUESTION') ?></span>
                                    </span>
                                </button>
                                <button id="skip-question-btn" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-md spt-hidden" onclick="SmartTest.moveToNextQuestion(true)">
                                    <span class="ui-btn-text">
                                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_SKIP_QUESTION') ?></span>
                                    </span>
                                </button>
                            <?php else: ?>
                                <button id="check-answer-btn" class="ui-btn --air --style-filled ui-btn-no-caps ui-btn-md" onclick="SmartTest.nextStep()">
                                    <span class="ui-btn-text">
                                        <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_NEXT') ?></span>
                                    </span>
                                </button>
                            <?php endif; ?>
                        </div>
                        
                        <div class="d-flex align-items-center">
                            <div id="attempts-info" class="mr-3 spt-text-sm"></div>
                            <button id="finish-test-early-btn" class="ui-btn --air --style-filled-boost ui-btn-no-caps ui-btn-md spt-hidden" onclick="SmartTest.finishTestEarly()">
                                <span class="ui-btn-text">
                                    <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_FINISH_EARLY') ?></span>
                                </span>
                            </button>
                        </div>
                    </div>
                    
                </div>

                <!-- Экран завершения -->
                <div id="test-result-screen" class="spt-hidden">
                    <div>
                        <h3>Тест завершен!</h3>
                        <p>Ваши ответы отправлены на проверку.</p>
                        <div class="mt-3">
                            <button
                                    class="ui-btn --air --style-filled-success ui-btn-no-caps ui-btn-lg"
                                    onclick="location.reload()"
                            >
                                <span class="ui-btn-text">
                                    <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_TEST_AGAIN') ?></span>
                                </span>
                            </button>
                            <a href="/smartperftesting/"
                               class="ui-btn --air --style-outline ui-btn-no-caps ui-btn-lg --with-left-icon ui-btn-icon-back ui-icon-set__scope">
                            <span class="ui-btn-text">
                                <span class="ui-btn-text-inner"><?= Loc::getMessage('SMART_TEST_BACK_TO_LIST') ?></span>
                            </span>
                            </a>
                        </div>
                    </div>
                </div>

            <?php endif; ?>

        </div>
    </div>
</div>


