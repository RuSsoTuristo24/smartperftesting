# Changelog — компонент `smartperftesting:question.list`

Формат основан на Keep a Changelog, даты в формате `YYYY-MM-DD`.

## [Unreleased]

### Changed
- Компонент переименован: `smartperftesting:testing.edit` → `smartperftesting:question.list`
  - Переименована папка компонента: `install/components/smartperftesting/testing.edit/` → `question.list/`
  - Переименован класс компонента: `SmartPerfTestingEditComponent` → `SmartPerfQuestionListComponent`
  - Обновлены все вызовы компонента в коде и документации
  - Обновлена документация: `docs/components/testing.edit/` → `docs/components/question.list/`
  - Обновлены тесты: `dev/components/testing.edit.php` → `question.list.php`

### Added
- Базовая документация компонента в `docs/components/question.list/overview.md`.
- План работ по компоненту в `docs/components/question.list/plan.md`.
- Локальный changelog для компонента.
- Инструкции для AI в `docs/components/question.list/AI_CONTEXT.md`.
- Локализация компонента:
  - `lang/ru/class.php` — фразы для класса компонента (ошибки, системные сообщения);
  - `templates/.default/lang/ru/template.php` — фразы для шаблона (тексты интерфейса, кнопки, JS-сообщения);
  - `lang/ru/.parameters.php` — фразы для параметров компонента.
- Dev-скрипты для тестирования:
  - `dev/services/TestingEditService.php` — тесты бизнес-логики `TestingEditService`;
  - `dev/components/question.list.php` — интеграционные тесты компонента `question.list`;
  - обновлён `dev/run_all_tests.php` для запуска всех тестов модуля;
  - создан `dev/README.md` с описанием структуры тестов.

### Changed
- В компоненте `smartperftesting:question.list` (`class.php`) добавлены PHPDoc-комментарии и строгие типы (`array`, `void`, `int`) для повышения читаемости и фиксирования публичного контракта без изменения бизнес-логики.
- В шаблоне компонента `question.list` вынесены CSS и JS в отдельные файлы `templates/.default/style.css` и `templates/.default/script.js`, подключаемые через `Asset::getInstance()->addCss/addJs`, без изменения поведения списка вопросов и AJAX-сценариев.
- Полностью обновлена локализация компонента по стандарту Bitrix:
  - Создан `lang/ru/class.php` для фраз класса компонента (ошибки, системные сообщения);
  - Создан `templates/.default/lang/ru/template.php` — все тексты интерфейса вынесены в локализацию;
  - Обновлён `lang/ru/.parameters.php` — локализация параметров компонента;
  - В шаблоне `template.php` все хардкод-тексты заменены на `Loc::getMessage()`;
  - В `script.js` уведомления используют `BX.message['MESSAGE_CODE']` вместо хардкода.
- Обновлён `TestingEditService` для использования `Result` вместо исключений:
  - `getTestDataAndQuestions()` теперь возвращает `Result` с данными или ошибками;
  - `updateQuestionSort()` теперь возвращает `Result`;
  - `deleteQuestion()` теперь возвращает `Result`;
  - Компонент обновлён для работы с `Result` вместо `try-catch`.
- Компонент обновлён для работы с `Result` из `TestingEditService`:
  - `executeComponent()` обрабатывает ошибки через `Result::getErrors()` вместо `try-catch`;
  - AJAX-действия (`updateSortAction`, `deleteQuestionAction`) обрабатывают ошибки через `Result::getErrors()`.
- Реорганизована структура тестов:
  - тесты сервисов перемещены в `dev/services/`;
  - тесты компонентов перемещены в `dev/components/`;
  - обновлён `dev/run_all_tests.php` для использования новой структуры.

### Fixed
- Исправлена структура lang-файлов для шаблона:
  - Lang-файл для шаблона создан в `templates/.default/lang/ru/template.php` (стандарт Bitrix);
  - В шаблоне добавлена загрузка lang-файла для JavaScript через `$this->IncludeLangFile('', false, true)` и передача в `BX.message()` через `Json::encode()`;
  - Теперь все фразы из `template.php` корректно доступны в JavaScript через `BX.message['MESSAGE_CODE']`.
- Заменены кастомные элементы на стандартные Bitrix UI:
  - Кастомные иконки `custom-icon-up` и `custom-icon-down` заменены на стандартные `ui-btn-icon-angle-up` и `ui-btn-icon-angle-down`;
  - Нативный `confirm()` заменён на стандартный диалог `BX.UI.Dialogs.MessageBox.confirm()`;
  - Удалены кастомные CSS-стили для иконок (`.custom-icon-up`, `.custom-icon-down`);
  - Обновлены обработчики кликов для корректной работы с иконками внутри кнопок;
  - Добавлено явное подключение `Extension::load('ui.buttons.icons')` для загрузки CSS иконок кнопок.
- Исправлена работа диалога подтверждения удаления:
  - Исправлена сигнатура вызова `BX.UI.Dialogs.MessageBox.confirm()` (title передается как второй параметр);
  - Функция `deleteQuestion()` теперь возвращает Promise, что позволяет диалогу автоматически закрываться после успешного удаления;
  - Улучшена обработка ошибок при удалении вопроса.

