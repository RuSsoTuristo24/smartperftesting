# Changelog — компонент `smartperftesting:question.edit`

Формат основан на Keep a Changelog, даты в формате `YYYY-MM-DD`.

## [Unreleased]

### Added
- Базовая документация компонента в `docs/components/question.edit/overview.md`.
- План работ по компоненту в `docs/components/question.edit/plan.md`.
- Локальный changelog для компонента.
- Инструкции для AI в `docs/components/question.edit/AI_CONTEXT.md`.
- Отдельные файлы `templates/.default/script.js` и `templates/.default/style.css` для фронтенда компонента.

### Changed
- В компоненте `smartperftesting:question.edit` (`class.php`) добавлены PHPDoc-комментарии и строгие типы для повышения читаемости и фиксирования публичного контракта.
- В шаблоне компонента `question.edit` вынесены CSS и JS в отдельные файлы `templates/.default/style.css` и `templates/.default/script.js`, подключаемые через `Asset::getInstance()->addCss/addJs`.
- Полностью обновлена локализация компонента по стандарту Bitrix:
  - Создан `lang/ru/class.php` для фраз класса компонента (ошибки, системные сообщения);
  - Создан `templates/.default/lang/ru/template.php` — все тексты интерфейса вынесены в локализацию;
  - Обновлён `lang/ru/.parameters.php` — локализация параметров компонента;
  - В шаблоне `template.php` все хардкод-тексты заменены на `Loc::getMessage()`;
  - В `script.js` уведомления используют `BX.message['MESSAGE_CODE']` вместо хардкода;
  - В шаблоне добавлена загрузка lang-файла для JavaScript через `$this->IncludeLangFile('', false, true)` и передача в `BX.message()` через `Json::encode()`.

### Fixed
- (пока пусто)

