<?php
/**
 * @global CMain $APPLICATION
 * @global CDatabase $DB
 * @global CUser $USER
 */

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;

$module_id = 'smartperftesting';

// Загружаем модуль
Loader::includeModule($module_id);

$moduleAccess = $APPLICATION->GetGroupRight($module_id);

// Опции модуля
$aTabs = [
    [
        'DIV' => 'main',
        'TAB' => Loc::getMessage('SMART_PERF_TESTING_TAB_MAIN'),
        'ICON' => '',
        'TITLE' => Loc::getMessage('SMART_PERF_TESTING_TAB_MAIN_TITLE')
    ],
];

$tabControl = new CAdminTabControl('tabControl', $aTabs);

// Обработка сохранения
$request = Context::getCurrent()->getRequest();
if ($request->isPost() && check_bitrix_sessid() && $moduleAccess >= 'W')
{
    if ($request['Update'])
    {
        Option::set($module_id, 'api_key', $request->get('api_key'));
        Option::set($module_id, 'llm_url', $request->get('llm_url'));
        Option::set($module_id, 'llm_model', $request->get('llm_model'));
        Option::set($module_id, 'llm_temperature', $request->get('llm_temperature'));
        Option::set($module_id, 'check_mode', $request->get('check_mode'));
        Option::set($module_id, 'webhook_url', $request->get('webhook_url'));
        Option::set($module_id, 'enable_two_factor_auth', $request->get('enable_two_factor_auth') === 'Y' ? 'Y' : 'N');
        Option::set($module_id, 'webhook_message_send_url', $request->get('webhook_message_send_url'));
        Option::set($module_id, 'bot_id', $request->get('bot_id'));
        Option::set($module_id, 'client_id', $request->get('client_id'));
        Option::set($module_id, 'admin_external_ids', $request->get('admin_external_ids'));
        Option::set($module_id, 'enable_debug_log', $request->get('enable_debug_log') === 'Y' ? 'Y' : 'N');
        
        // Сохранение промпта в файл
        if ($request->get('system_prompt') !== null)
        {
            $promptContent = $request->get('system_prompt');
            $result = \SmartPerfTesting\Internal\Service\PromptManager::savePrompt($promptContent);
            if (!$result['success'])
            {
                CAdminMessage::ShowMessage([
                    "TYPE" => "ERROR",
                    "MESSAGE" => 'Ошибка сохранения промпта',
                    "DETAILS" => $result['error'],
                    "HTML" => true
                ]);
            }
        }
    }
    elseif ($request['RestoreDefaults'])
    {
        Option::delete($module_id);
    }

    if ($request['back_url_settings'] <> '')
    {
        LocalRedirect($request['back_url_settings']);
    }
    else
    {
        LocalRedirect($request->getRequestedPage() . '?mid=' . urlencode($module_id) . '&lang=' . urlencode(LANGUAGE_ID) . '&' . $tabControl->ActiveTabParam());
    }
}

if ($moduleAccess >= 'R'):
    $tabControl->Begin();
    ?>
    <form method="post" action="<?echo $request->getRequestedPage()?>?mid=<?=urlencode($module_id)?>&amp;lang=<?=LANGUAGE_ID?>">
    <?php
    $tabControl->BeginNextTab();
    ?>
        <tr>
            <td width="40%">
                <label for="api_key"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_API_KEY')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="50" maxlength="255" value="<?=htmlspecialcharsbx(Option::get($module_id, 'api_key', ''))?>" name="api_key" id="api_key">
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="llm_url"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_LLM_URL')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="50" maxlength="255" value="<?=htmlspecialcharsbx(Option::get($module_id, 'llm_url', 'https://api.openai.com/v1/chat/completions'))?>" name="llm_url" id="llm_url">
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="llm_model"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_LLM_MODEL')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="50" maxlength="255" value="<?=htmlspecialcharsbx(Option::get($module_id, 'llm_model', 'gpt-4o'))?>" name="llm_model" id="llm_model">
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="llm_temperature"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_LLM_TEMPERATURE')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="10" maxlength="4" value="<?=htmlspecialcharsbx(Option::get($module_id, 'llm_temperature', '0.1'))?>" name="llm_temperature" id="llm_temperature">
                <span style="color: #666; font-size: 11px;">От 0.0 (детерминированно) до 2.0 (креативно)</span>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="check_mode"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_CHECK_MODE')?>:</label>
            </td>
            <td width="60%">
                <?php
                $currentMode = Option::get($module_id, 'check_mode', 'batch');
                ?>
                <select name="check_mode" id="check_mode">
                    <option value="batch" <?=$currentMode === 'batch' ? 'selected' : ''?>><?=Loc::getMessage('SMART_PERF_TESTING_OPT_CHECK_MODE_BATCH')?></option>
                    <option value="instant" <?=$currentMode === 'instant' ? 'selected' : ''?>><?=Loc::getMessage('SMART_PERF_TESTING_OPT_CHECK_MODE_INSTANT')?></option>
                </select>
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    <strong>Batch:</strong> проверка в конце, статистика<br>
                    <strong>Instant:</strong> проверка сразу, повторы до правильного ответа
                </div>
            </td>
        </tr>
        <tr class="heading">
            <td colspan="2" style="font-weight: bold; background-color: #e8f4ff; padding: 8px 10px; border-top: 2px solid #4a9cdb; text-align: left;">
                Интеграция с внешним порталом
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="webhook_url">Webhook URL для получения данных пользователя:</label>
            </td>
            <td width="60%">
                <input type="text" size="80" maxlength="500" value="<?=htmlspecialcharsbx(Option::get($module_id, 'webhook_url', ''))?>" name="webhook_url" id="webhook_url">
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    Пример: https://your-portal.bitrix24.ru/rest/17/xxxxx/user.get.json<br>
                    В URL будет добавлен параметр ?FILTER[ID]=USER_ID
                </div>
            </td>
        </tr>
        <tr class="heading">
            <td colspan="2" style="font-weight: bold; background-color: #e8f4ff; padding: 8px 10px; border-top: 2px solid #4a9cdb; text-align: left;">
                Настройки двухфакторной аутентификации
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="enable_two_factor_auth">Включить двухфакторную аутентификацию:</label>
            </td>
            <td width="60%">
                <input type="checkbox" name="enable_two_factor_auth" id="enable_two_factor_auth" value="Y" <?=Option::get($module_id, 'enable_two_factor_auth', 'N') === 'Y' ? 'checked' : ''?>>
            </td>
        </tr>
        <tr class="heading">
            <td colspan="2" style="font-weight: bold; background-color: #e8f4ff; padding: 8px 10px; border-top: 2px solid #4a9cdb; text-align: left;">
                <?=Loc::getMessage('SMART_PERF_TESTING_OPT_ACCESS_SECTION')?>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="enable_debug_log"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_ENABLE_DEBUG_LOG')?>:</label>
            </td>
            <td width="60%">
                <input type="checkbox" name="enable_debug_log" id="enable_debug_log" value="Y" <?=Option::get($module_id, 'enable_debug_log', 'Y') === 'Y' ? 'checked' : ''?>>
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    <?=Loc::getMessage('SMART_PERF_TESTING_OPT_ENABLE_DEBUG_LOG_HINT')?>
                </div>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="admin_external_ids"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_ADMIN_EXTERNAL_IDS')?>:</label>
            </td>
            <td width="60%">
                <input
                    type="text"
                    size="40"
                    maxlength="255"
                    value="<?=htmlspecialcharsbx(Option::get($module_id, 'admin_external_ids', '1066848'))?>"
                    name="admin_external_ids"
                    id="admin_external_ids"
                >
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    <?=Loc::getMessage('SMART_PERF_TESTING_OPT_ADMIN_EXTERNAL_IDS_HINT')?>
                </div>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="webhook_message_send_url"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_WEBHOOK_MESSAGE_SEND_URL')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="80" maxlength="500" value="<?=htmlspecialcharsbx(Option::get($module_id, 'webhook_message_send_url', ''))?>" name="webhook_message_send_url" id="webhook_message_send_url">
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    Пример: https://your-portal.bitrix24.ru/rest/1/xxxxx/imbot.message.add.json<br>
                    В URL будут автоматически добавлены параметры DIALOG_ID и MESSAGE
                </div>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="bot_id"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_BOT_ID')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="20" maxlength="50" value="<?=htmlspecialcharsbx(Option::get($module_id, 'bot_id', '1'))?>" name="bot_id" id="bot_id">
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    ID бота, от имени которого отправляются сообщения (например, 123)
                </div>
            </td>
        </tr>
        <tr>
            <td width="40%">
                <label for="client_id"><?=Loc::getMessage('SMART_PERF_TESTING_OPT_CLIENT_ID')?>:</label>
            </td>
            <td width="60%">
                <input type="text" size="50" maxlength="255" value="<?=htmlspecialcharsbx(Option::get($module_id, 'client_id', 'smartperftesting_bot'))?>" name="client_id" id="client_id">
                <div style="margin-top: 5px; color: #666; font-size: 11px;">
                    Идентификатор клиента для вебхука (например, smartperftesting_bot)
                </div>
            </td>
        </tr>
        <tr class="heading">
            <td colspan="2" style="font-weight: bold; background-color: #e8f4ff; padding: 8px 10px; border-top: 2px solid #4a9cdb; text-align: left;">
                <?=Loc::getMessage('SMART_PERF_TESTING_OPT_PROMPT_SECTION')?>
            </td>
        </tr>
        <tr>
            <td colspan="2" class="adm-detail-valign-top" style="padding: 15px 0;">
                <div style="max-width: 100%; overflow: hidden;">
                    <label for="system_prompt" style="font-weight: bold; display: block; margin-bottom: 5px;">
                        <?=Loc::getMessage('SMART_PERF_TESTING_OPT_SYSTEM_PROMPT')?>:
                    </label>
                    <textarea 
                        rows="20" 
                        name="system_prompt" 
                        id="system_prompt" 
                        wrap="soft"
                        style="font-family: monospace; font-size: 12px; width: 100%; box-sizing: border-box; resize: vertical; overflow-x: auto;"><?=htmlspecialcharsbx(\SmartPerfTesting\Internal\Service\PromptManager::getPrompt())?></textarea>
                    <div style="margin-top: 5px; color: #666; font-size: 11px;">
                        <?=Loc::getMessage('SMART_PERF_TESTING_OPT_PROMPT_FILE_PATH')?>: <code>/upload/smartperftesting/system_prompt.txt</code>
                    </div>
                </div>
            </td>
        </tr>
    <?php
    $tabControl->Buttons();
    ?>
        <input type="submit" name="Update" value="<?=Loc::getMessage("MAIN_SAVE")?>" title="<?=Loc::getMessage("MAIN_OPT_SAVE_TITLE")?>" class="adm-btn-save">
        <input type="submit" name="RestoreDefaults" title="<?=Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS")?>" OnClick="return confirm('<?=AddSlashes(Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS_WARNING"))?>')" value="<?=Loc::getMessage("MAIN_RESTORE_DEFAULTS")?>">
        <?=bitrix_sessid_post();?>
    <?php
    $tabControl->End();
    ?>
    </form>
<?php
endif;
