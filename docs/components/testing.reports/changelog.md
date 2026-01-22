# Changelog — компонент `smartperftesting:testing.reports`

Формат основан на Keep a Changelog, даты в формате `YYYY-MM-DD`.

## [Unreleased]

## [2024-12-23] - Просмотр детальных результатов и учёт настроек теста

### Fixed
- Добавлена поддержка настроек теста для AI комментариев:
  - `SHOW_AI_COMMENTS` — при выключении AI комментарии НЕ сохраняются в БД (аналогично `SAVE_ADMIN_AI_COMMENT`)
  - `SHOW_AI_COMMENTS_IN_RESULTS` — при выключении AI комментарии НЕ отображаются обычным пользователям в детальных результатах (администраторы видят всегда)
  - `SAVE_ADMIN_AI_COMMENT` — при выключении админские комментарии НЕ отображаются (даже администраторам)
- Исправлена логика в `TestingPassService::checkInstant()` — теперь `AI_COMMENT` сохраняется только если `SHOW_AI_COMMENTS = 'Y'`
- Исправлена логика в `TestingPassService::finalizeTest()` — теперь `AI_COMMENT` для FREE вопросов сохраняется только если `SHOW_AI_COMMENTS = 'Y'`
- Добавлена проверка в `ReportService::getAttemptDetails()`:
  - Администраторы всегда видят AI комментарии (если они есть в БД)
  - Обычные пользователи видят AI комментарии только если `SHOW_AI_COMMENTS_IN_RESULTS = 'Y'`
  - Админские комментарии видят только администраторы и только если `SAVE_ADMIN_AI_COMMENT = 'Y'`

## [2024-12-23] - Просмотр детальных результатов для всех пользователей

### Added
- Добавлена колонка "Длительность" в таблицу отчетов:
  - Расчет длительности прохождения теста в `ReportService::getReportsData()`.
  - Метод `ReportService::formatDuration()` для форматирования длительности в читаемый вид (например, "15 мин 30 сек" или "1 ч 20 мин").
  - Языковые фразы для длительности в `lang/ru/lib/Internal/Service/ReportService.php` (`SMART_PERF_TESTING_REPORT_DURATION_HOURS_SHORT`, `SMART_PERF_TESTING_REPORT_DURATION_MINUTES_SHORT`, `SMART_PERF_TESTING_REPORT_DURATION_SECONDS_SHORT`).
  - Фраза для заголовка колонки в `templates/.default/lang/ru/template.php` (`SMART_PERF_TESTING_REPORTS_TABLE_DURATION`).
- Возможность просмотра детальных результатов для всех пользователей (не только администраторов).
- Спойлеры (details/summary) для ответов типа MULTI в модальном окне детальных результатов.

### Changed
- Убрано ограничение `IS_ADMIN` для кнопки "Подробнее" в шаблоне `template.php`:
  - Теперь все пользователи могут просматривать детальные результаты своих попыток.
  - Проверка прав доступа выполняется на уровне сервиса в `ReportService::getAttemptDetails()`.
- Увеличена ширина модального окна детальных результатов с 800px до 1200px для лучшей читаемости.
- Улучшено отображение детальных результатов в модальном окне:
  - Исправлена проблема с левыми отступами в ответах пользователя и комментариях AI.
  - **Ответы пользователей**: сохранение форматирования без интерпретации markdown:
    - Экранирование HTML через `BX.util.htmlspecialchars()`
    - Сохранение переносов строк через замену `\n` на `<br>`
    - Использование `white-space: pre-wrap` для сохранения отступов в коде (SQL, PHP и т.д.)
    - Никакой интерпретации markdown (чтобы `_` в `table_name` не превращался в курсив)
  - **Комментарии AI**: обработка Markdown-разметки (`ReportsExport.processMarkdown()`):
    - Блоки кода с тройными обратными кавычками ``` преобразуются в `<pre><code>`
    - Inline-код с одинарными кавычками \` преобразуется в `<code>`
    - Жирный текст `**text**` или `__text__` → `<strong>`
    - Курсив `*text*` или `_text_` → `<em>`
  - Для вопросов типа SINGLE применены стили как для FREE (alert-стили без лишних отступов).
  - Для вопросов типа MULTI добавлены спойлеры для сворачивания/разворачивания ответов.
  - Единообразное форматирование для всех типов вопросов (FREE, SINGLE, MULTI).
  - Убраны отступы из template literals для чистого HTML-кода.

### Added (ранее)
- Базовая документация компонента в `docs/components/testing.reports/overview.md`.
- План работ по компоненту в `docs/components/testing.reports/plan.md`.
- Локальный changelog для компонента.
- Локализация компонента:
  - Создан `lang/ru/class.php` для фраз класса компонента (ошибки, системные сообщения).
  - Создан `templates/.default/lang/ru/template.php` — все тексты интерфейса вынесены в локализацию.
  - В шаблоне `template.php` все хардкод-тексты заменены на `Loc::getMessage()`.
  - В `script.js` уведомления используют `BX.message['MESSAGE_CODE']` вместо хардкода.

### Changed
- Рефакторинг компонента `testing.reports`:
  - Приведение `class.php` к стандарту (PHPDoc, строгие типы, обработка через `Result`).
  - Вынесение JavaScript из шаблона в отдельный файл `templates/.default/script.js`, подключаемый через `Asset::getInstance()->addJs()`.
  - Вынесение CSS из шаблона в отдельный файл `templates/.default/style.css`, подключаемый через `Asset::getInstance()->addCss()`.
  - Удаление inline-скриптов и inline-стилей из шаблона.
  - Улучшение `ReportService`: использование `Result` вместо исключений, удаление отладочного кода (fopen/fwrite).
  - Добавление предфильтров для AJAX-действий (`ActionFilter\Authentication`, `ActionFilter\Csrf`).

### Fixed
- Исправлена обработка ошибок: теперь используется `Result` вместо исключений для единообразной обработки ошибок.
- Удален отладочный код (запись в файл `/upload/wlog_bobot_3.txt`).

