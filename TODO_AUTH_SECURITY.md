# TODO: Улучшения безопасности авторизации

## Статус: ЗАВЕРШЕНО
**Дата начала:** 2026-01-18
**Дата завершения:** 2026-01-18

---

## Задачи

### 1. Rate Limiting [DONE]
- [x] Создать таблицу `smart_perf_testing_rate_limit` в install.sql
- [x] Создать ORM-модель `RateLimitTable`
- [x] Создать сервис `RateLimitService`
- [x] Интегрировать в контроллер `Auth`
- [x] Добавить агент для очистки старых записей (`RateLimitCleanupAgent`)
- [x] Добавить локализацию сообщений об ошибках

**Архитектура Rate Limiting:**
- Хранение: БД таблица `smart_perf_testing_rate_limit` (не сессия!)
- Ключ: IP_ADDRESS + ACTION_TYPE
- Лимит: 5 попыток за 5 минут
- Блокировка: до истечения 5-минутного окна с первой попытки
- Сброс: автоматический через 5 минут / ручной при успешной авторизации
- Очистка: агент каждые 30 минут удаляет записи старше 1 часа

**Типы действий с лимитами:**
- `identify` - идентификация пользователя
- `check_code` - проверка 2FA кода (критично для brute-force!)
- `generate_code` - генерация нового кода
- `save_manual` - сохранение ручных данных
- `complete_identification` - завершение идентификации

### 2. CSRF защита [DONE]
- [x] Убраны пустые `prefilters` в контроллере `Auth`
- [x] CSRF работает через дефолтные фильтры Bitrix D7 Controller
- [x] `BX.ajax.runAction` автоматически передаёт sessid

### 3. Race Condition токенов [DONE]
- [x] Изменён `validateIdentificationToken()` на атомарную операцию UPDATE с WHERE IS_USED='N'
- [x] Изменён `checkAuthCode()` на атомарную операцию UPDATE с WHERE IS_USED='N'
- [x] Добавлено логирование при обнаружении race condition

### 4. Дублирование catch-блоков [DONE]
- [x] Удалены все дубли в `identifyUserAction`
- [x] Удалены все дубли в `generateNewCodeAction`
- [x] Удалены все дубли в `checkAuthCodeAction`
- [x] Удалены все дубли в `saveManualUserDataAction`

### 5. Несоответствие сигнатур [DONE]
- [x] Исправлена сигнатура `saveManualUserData()` - убран параметр `$externalId`
- [x] Исправлен вызов в контроллере - убран `externalId` из параметров
- [x] Обновлён JavaScript - убрана передача `externalId`

### 6. Убрать авторизацию из параметров [DONE]
- [x] `saveManualUserData()` теперь берёт `externalId` ТОЛЬКО из сессии
- [x] При отсутствии сессии выбрасывается ошибка `ERROR_SESSION_EXPIRED`
- [x] Потенциальная уязвимость подмены ID устранена

### 7. Несогласованность работы с сессиями [DONE]
- [x] `session_regenerate_id(true)` оставлен для защиты от Session Fixation
- [x] Работает с Bitrix Session API

### 8. Обнуление кэша AccessChecker [DONE]
- [x] Добавлен вызов `AccessChecker::resetExternalUserId()` в `clearSession()`
- [x] Кэш сбрасывается при logout

### 9. Агент очистки rate limit [DONE]
- [x] Создан `RateLimitCleanupAgent::cleanExpiredRecords()`
- [x] Удаляет записи старше 1 часа
- [x] Запускается каждые 30 минут

---

## Changelog

### 2026-01-18

#### Новые файлы:
- `lib/Internal/Model/RateLimitTable.php` - ORM модель для rate limiting
- `lib/Internal/Service/RateLimitService.php` - сервис rate limiting
- `lib/Infrastructure/Agent/RateLimitCleanupAgent.php` - агент очистки
- `lang/ru/lib/Internal/Service/RateLimitService.php` - локализация

#### Изменённые файлы:

**install/db/mysql/install.sql:**
- Добавлена таблица `smart_perf_testing_rate_limit`

**lib/Infrastructure/Controller/Auth.php:**
- Добавлен `RateLimitService` в конструктор
- Добавлены проверки `checkOrThrow()` во все действия
- Удалены все дублирующиеся catch-блоки
- Убраны пустые `prefilters` (CSRF теперь работает)
- `saveManualUserDataAction` больше не принимает `externalId`
- При успешной авторизации вызывается `resetAll()` для сброса счётчиков
- Добавлены комментарии TODO для логирования

**lib/Internal/Service/AuthService.php:**
- `validateIdentificationToken()` - атомарная операция для защиты от race condition
- `checkAuthCode()` - атомарная операция для защиты от race condition
- `saveManualUserData()` - убран параметр `$externalId`, берётся только из сессии
- `clearSession()` - добавлен вызов `AccessChecker::resetExternalUserId()`
- Добавлены комментарии TODO для логирования

**lang/ru/lib/Internal/Service/AuthService.php:**
- Добавлена фраза `SMART_PERF_TESTING_AUTH_SERVICE_ERROR_SESSION_EXPIRED`

**install/components/smartperftesting/auth_form/templates/.default/script.js:**
- `handleManualRegisterForm()` больше не передаёт `externalId`
- Добавлены комментарии TODO для console.log

---

## Примечания

### Логирование
Все места с логированием помечены комментарием:
```php
// TODO: Логирование для отладки, можно удалить в продакшене
```

Для поиска и удаления в будущем:
```bash
grep -r "TODO: Логирование для отладки" lib/
```

### Миграция БД
После обновления модуля нужно выполнить SQL из `install.sql` для создания таблицы `smart_perf_testing_rate_limit`.

### Регистрация агента
Агент `RateLimitCleanupAgent::cleanExpiredRecords()` нужно зарегистрировать:
```php
CAgent::AddAgent(
    "\\SmartPerfTesting\\Infrastructure\\Agent\\RateLimitCleanupAgent::cleanExpiredRecords();",
    "smartperftesting",
    "N",
    1800, // каждые 30 минут
    "",
    "Y"
);
```

---

## Проверка безопасности после изменений

| Угроза | Защита | Статус |
|--------|--------|--------|
| Brute-force 2FA | Rate Limiting (5 попыток / 5 мин) | ✅ |
| CSRF | Дефолтные фильтры Bitrix Controller | ✅ |
| Race Condition токенов | Атомарные UPDATE операции | ✅ |
| Session Fixation | session_regenerate_id(true) | ✅ |
| Подмена externalId | Только из сессии, не из параметров | ✅ |
| Token Reuse | IS_USED='Y' после использования | ✅ |
| SQL Injection | ORM + параметризация | ✅ |
| Устаревшие кэши | resetExternalUserId() при logout | ✅ |
