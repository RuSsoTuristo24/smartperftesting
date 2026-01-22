# Dev-тесты модуля `smartperftesting`

Эта папка содержит dev-скрипты для тестирования функционала модуля.

## 📁 Структура

```
dev/
├── README.md                    # Этот файл
├── run_all_tests.php            # Запуск всех тестов
├── services/                     # Тесты сервисов
│   ├── TestService.php          # Тесты TestService
│   └── TestingEditService.php   # Тесты TestingEditService
└── components/                   # Тесты компонентов
    ├── test.edit.php            # Тесты компонента test.edit
    └── question.list.php        # Тесты компонента question.list
```

## 🚀 Запуск тестов

### Запуск всех тестов

```
/local/modules/smartperftesting/dev/run_all_tests.php
```

Этот скрипт запускает все тесты модуля по очереди:
- Тесты сервисов (`TestService`, `TestingEditService`)
- Тесты компонентов (`test.edit`, `question.list`)

### Запуск отдельных тестов

#### Тесты сервисов

- `dev/services/TestService.php` — тесты `TestService`
- `dev/services/TestingEditService.php` — тесты `TestingEditService`

#### Тесты компонентов

- `dev/components/test.edit.php` — тесты компонента `test.edit`
- `dev/components/question.list.php` — тесты компонента `question.list`

## 📝 Структура тестов

Все тесты написаны как простые PHP-скрипты с функциями-помощниками:

- `assertTrue($condition, $message)` — проверка условия
- `assertEquals($expected, $actual, $message)` — проверка равенства

Тесты автоматически очищают созданные данные после выполнения.

## ⚠️ Важные замечания

1. **Права администратора**: Некоторые тесты требуют прав администратора модуля. Если тесты запускаются не под админом, они могут не пройти.

2. **Контекст Bitrix**: Все тесты должны запускаться в контексте Bitrix (через браузер или с корректным `DOCUMENT_ROOT`).

3. **Очистка данных**: Тесты автоматически удаляют созданные тесты и вопросы после выполнения, но при ошибках может потребоваться ручная очистка.

## 🔗 Связанные документы

- **Документация компонентов**: `docs/components/README.md`
- **Общая документация модуля**: `docs/README.md`

---

**Последнее обновление**: 2025-01-XX

