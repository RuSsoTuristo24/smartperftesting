# Changelog — компонент `smartperftesting:test.edit`

Формат основан на Keep a Changelog, даты в формате `YYYY-MM-DD`.

## [Unreleased]

### Added
- Базовая документация компонента в `docs/components/test.edit/overview.md`.
- План работ по компоненту в `docs/components/test.edit/plan.md`.
- Локальный changelog для компонента.
- Dev-скрипт `dev/test_TestService.php` для проверки логики `SmartPerfTesting\Internal\Service\TestService`.
- Dev-скрипт `dev/test_TestEditComponent.php` для интеграционного тестирования компонента `smartperftesting:test.edit`.
 - Новая настройка теста `ALLOW_OVERDUE_WITH_PENALTY`:
   - Чекбокс в форме редактирования теста, который включает режим продолжения теста после истечения времени с начислением штрафов.
   - Поле сохраняется в таблицу `smart_perf_testing_test` и используется сервисом `TestingPassService` при подсчёте результата.

### Changed
- В компоненте `smartperftesting:test.edit` (`class.php`) добавлены PHPDoc-комментарии и строгие типы (`array`, `void`) для повышения читаемости и фиксирования публичного контракта без изменения бизнес-логики.
- В шаблоне компонента `test.edit` вынесены CSS и JS в отдельные файлы `templates/.default/style.css` и `templates/.default/script.js`, подключаемые через `Asset::getInstance()->addCss/addJs`, без изменения поведения формы и AJAX-сценария.
- Полностью обновлена локализация компонента по стандарту Bitrix:
  - Создан `lang/ru/class.php` для фраз класса компонента (ошибки, системные сообщения);
  - Обновлён `lang/ru/template.php` — все тексты интерфейса вынесены в локализацию;
  - Обновлён `lang/ru/.parameters.php` — локализация параметров компонента;
  - В шаблоне `template.php` все хардкод-тексты заменены на `Loc::getMessage()`;
  - В `script.js` уведомления используют `BX.message['MESSAGE_CODE']` вместо хардкода.

### Changed
- **Вынесена бизнес-логика из компонента в сервисы:**
  - Проверка прав администратора перенесена в `TestService::getTestData()` и `TestService::saveTest()`;
  - Компонент теперь только вызывает методы сервиса и обрабатывает результаты, без бизнес-логики;
  - Удалены прямые вызовы `TestService::isAdmin()` из компонента.

### Fixed
- Исправлена структура lang-файлов для шаблона:
  - Lang-файл для шаблона перемещён из `lang/ru/template.php` в `templates/.default/lang/ru/template.php` (стандарт Bitrix);
  - В шаблоне добавлена загрузка lang-файла для JavaScript через `$this->IncludeLangFile('', false, true)` и передача в `BX.message()` через `Json::encode()`;
  - Теперь все фразы из `template.php` корректно доступны в JavaScript через `BX.message['MESSAGE_CODE']`.


