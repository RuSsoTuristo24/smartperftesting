# Changelog — компонент `smartperftesting:testing.pass`

Формат основан на Keep a Changelog, даты в формате `YYYY-MM-DD`.

## [Unreleased]

### Fixed
- Исправлено некорректное отображение стрелочки "Назад" на кнопках возврата к списку тестов
  - Добавлено подключение расширения `ui.buttons.icons` в `Extension::load()` для корректной загрузки стилей иконок кнопок

### Security
- **Критическое исправление уязвимости безопасности**:
  - Убрана возможность передачи `externalUserId` с клиента в метод `startTestAction()` компонента
  - Убран параметр `$externalUserId` из метода `TestingPassService::startTest()` — теперь ID пользователя берется только из серверной сессии
  - Добавлен централизованный метод `TestingPassService::validateAttemptAccess()` для проверки принадлежности попытки текущему пользователю
  - Добавлена валидация доступа во всех AJAX-методах сервиса: `saveAnswer()`, `checkInstant()`, `skipQuestion()`, `resumeTest()`, `finishTestByTimer()`, `openQuestion()`, `skipToQuestion()`, `getQuestionStatuses()`, `finishTestEarly()`
  - Обновлен JavaScript (`script.js`): убрана передача `externalUserId` в запросе `startTest`
  - Добавлены языковые фразы для ошибок безопасности: `SMART_PERF_TESTING_INVALID_ATTEMPT_ID`, `SMART_PERF_TESTING_ACCESS_DENIED_ATTEMPT_ANOTHER_USER`, `SMART_PERF_TESTING_USER_NOT_IDENTIFIED`
  - Добавлено логирование попыток несанкционированного доступа в `/upload/smartperftesting/security.log`

### Added
- Создана документация компонента:
  - `overview.md` — техническое описание компонента
  - `plan.md` — план рефакторинга
  - `AI_CONTEXT.md` — инструкции для AI
  - `changelog.md` — история изменений
- Добавлен PHPDoc к классу компонента и всем методам
- Добавлены строгие типы к методам компонента
- Добавлен вспомогательный метод `formatErrorsForAjax()` для унификации обработки ошибок в AJAX-действиях
 - Поддержка режима штрафов по времени (`ALLOW_OVERDUE_WITH_PENALTY`):
   - При включенной настройке тест продолжает работу после истечения `DURATION`, пользователь видит таймер "в минус" и уведомление о штрафном режиме.
   - На бэкенде в `TestingPassService` начисляется штраф 1 балл за каждые 10 минут просрочки, флаг просрочки фиксируется в `AttemptTable::IS_OVERDUE`.

### Changed
- Рефакторинг бэкенда:
  - Добавлены строгие типы к методам: `configureActions(): array`, `onPrepareComponentParams(): array`, `executeComponent(): void`
  - Добавлены строгие типы к параметрам и возвращаемым значениям всех AJAX-действий
  - Улучшена обработка ошибок: вынесена в отдельный метод `formatErrorsForAjax()`
  - Улучшено форматирование кода в соответствии с PSR-12 (фигурные скобки на новой строке)
  - Удален закомментированный код (методы `identifyUserAction`, `checkAuthCodeAction`, `saveManualUserDataAction`)
  - Удалены закомментированные строки в методе `executeComponent()`
  - **Вынесена бизнес-логика из компонента в сервис**:
    - Метод `getUsersAllAttempts()` перенесен из компонента в `TestingPassService::getUsersAllAttempts()`
    - Компонент теперь использует метод сервиса через `$this->testingPassService->getUsersAllAttempts()`
    - Улучшена обработка ошибок: используется стандартный `Result` вместо исключений
- Рефакторинг фронтенда:
  - Удалены inline-стили из шаблона (`<style>` для `#timer-display`)
  - Стили для таймера перенесены в `style.css`
  - Удален пустой блок `<script>` из шаблона
  - **Заменена кастомная реализация таймера на стандартный Bitrix UI компонент `ui.countdown`**:
    - Подключено расширение `Extension::load("ui.countdown")` в шаблоне
    - Заменены методы `startTimer()`, `stopTimer()`, `updateTimerDisplay()` на использование `BX.UI.Countdown`
    - Удалено свойство `timerInterval`, добавлено `countdownInstance`
    - Добавлен метод `calculateRemainingSeconds()` для вычисления оставшегося времени
    - Таймер теперь использует стандартный API Bitrix с автоматическим форматированием и колбэком `onTimerEnd`
  - **Локализация JS**:
    - Удален хардкод сообщений `BX.message({...})` из `script.js` (строки 22-96)
    - Добавлена загрузка lang-файла в шаблон через `$this->IncludeLangFile('', false, true)`
    - Добавлена передача фраз в `BX.message()` через `Json::encode()` в конце шаблона
    - Добавлены все недостающие фразы в `lang/ru/templates/.default/template.php`
    - Обновлены тексты существующих фраз для соответствия хардкоду из `script.js`

### Fixed
- Улучшена читаемость кода за счет добавления PHPDoc и строгих типов
- Устранено дублирование кода обработки ошибок в AJAX-действиях
- Исправлена проблема с автозагрузкой класса `TestPassException`: добавлена регистрация в `include.php`

