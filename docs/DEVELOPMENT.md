# Руководство по разработке модуля Smart Performance Testing

> **См. также:**
> - [README.md](README.md) — общая документация модуля
> - [components/README.md](components/README.md) — документация по компонентам
> - [components/LOCALIZATION.md](components/LOCALIZATION.md) — подробное руководство по локализации
> - [components/CSS_STYLES.md](components/CSS_STYLES.md) — подробное руководство по работе со стилями (CSS)

## Содержание

1. [Структура модуля](#структура-модуля)
2. [Конфигурация модуля (.settings.php)](#конфигурация-модуля-settingsphp)
3. [Регистрация классов в автозагрузчике](#регистрация-классов-в-автозагрузчике)
4. [Добавление таблиц в базу данных](#добавление-таблиц-в-базу-данных)
5. [Локализация](#локализация)
6. [Стиль кода и стандарты](#стиль-кода-и-стандарты)
7. [Архитектурные принципы](#архитектурные-принципы)
8. [Безопасность](#безопасность)

---

## Структура модуля

### Архитектурная схема модуля

```
smartperftesting/
├── lib/                          # Исходный код модуля
│   ├── Infrastructure/           # Внешний слой (техническая реализация)
│   │   ├── Controller/           # API эндпоинты (AJAX, REST)
│   │   └── Agent/                # Фоновые задачи (агенты)
│   ├── Public/                   # Публичное API (внешний интерфейс)
│   │   ├── Provider/             # Операции чтения (для внешних модулей)
│   │   └── Command/              # Операции записи (для внешних модулей)
│   └── Internal/                 # Внутренняя логика (ядро домена)
│       ├── Service/              # Бизнес-логика
│       ├── Model/                # ORM-таблицы (*Table)
│       ├── Repository/           # Абстракция персистентности
│       ├── Access/               # Управление доступом
│       ├── Helper/               # Вспомогательные классы
│       └── Exception/            # Исключения модуля
├── install/                      # Файлы установки
│   ├── components/               # Компоненты Bitrix
│   │   └── smartperftesting/     # Компоненты модуля
│   ├── templates/                # Шаблоны сайта
│   │   └── smartperftesting/     # Шаблон для публичных страниц
│   ├── public/                   # Публичные страницы
│   ├── db/                       # SQL-скрипты
│   └── js/                       # JavaScript-файлы (если есть)
├── lang/                         # Языковые файлы
├── docs/                         # Документация
├── .settings.php                 # Конфигурация модуля (регистрация контроллеров)
└── include.php                   # Регистрация автозагрузки классов
```

### Принцип работы слоёв

**Infrastructure → Public → Internal** (только в эту сторону)

- **Infrastructure** — точки входа из системы (контроллеры, агенты), не содержит бизнес-логики
  - Контроллеры обрабатывают HTTP-запросы и делегируют работу сервисам
  - Агенты выполняют фоновые задачи, вызывая методы сервисов
- **Public** — публичное API для внешних модулей/интеграций
  - Provider — операции чтения данных для внешних модулей
  - Command — операции изменения данных для внешних модулей
- **Internal** — внутренняя кухня модуля, используется только внутри модуля
  - Service — вся бизнес-логика модуля
  - Model — ORM-классы для работы с БД
  - Access — проверка прав доступа
  - Helper — вспомогательные утилиты

### Паттерны разработки для AI

**При реализации функциональности:**

1. **Определите тип операции:**
   - Чтение данных → используйте существующие сервисы или создайте новый метод в `Internal/Service/`
   - Изменение данных → создайте/используйте метод в `Internal/Service/`
   - API эндпоинт → создайте действие в `Infrastructure/Controller/`
   - Компонент Bitrix → создайте компонент в `install/components/smartperftesting/`

2. **Размещение кода:**
   - Бизнес-логика → `Internal/Service/`
   - Работа с БД → `Internal/Model/` (ORM-классы)
   - Проверка прав → внутри методов сервисов или `Internal/Access/`
   - HTTP-обработка → `Infrastructure/Controller/`

3. **Поток выполнения:**
   ```
   Компонент/Контроллер → Сервис → ORM-модель → БД
                       ↓
                    Валидация, проверка прав, бизнес-логика
   ```

**Пример шаблона реализации:**

```php
// Infrastructure/Controller/Example.php
namespace SmartPerfTesting\Infrastructure\Controller;

use Bitrix\Main\Engine\Controller;
use SmartPerfTesting\Internal\Service\ExampleService;

class Example extends Controller
{
    public function doSomethingAction(array $params): array
    {
        // Валидация входных данных
        // ...
        
        // Вызов сервиса
        $service = new ExampleService();
        $result = $service->doSomething($params);
        
        // Обработка результата
        return ['success' => true, 'data' => $result];
    }
}

// Internal/Service/ExampleService.php
namespace SmartPerfTesting\Internal\Service;

use SmartPerfTesting\Internal\Model\ExampleTable;

class ExampleService
{
    public function doSomething(array $params): array
    {
        // Проверка прав доступа
        // Бизнес-логика
        // Работа с ORM
        return ExampleTable::getList([...])->fetchAll();
    }
}
```

---

## Конфигурация модуля (.settings.php)

Файл `.settings.php` используется для регистрации контроллеров модуля в системе Bitrix. Контроллеры находятся в слое `Infrastructure/Controller/` и используются для обработки AJAX-запросов и REST API.

### Структура файла

**Файл**: `/local/modules/smartperftesting/.settings.php`

```php
<?php

return [
    'controllers' => [
        'value' => [
            'namespaces' => [
                '\\SmartPerfTesting\\Infrastructure\\Controller',  // Namespace контроллеров
            ],
            'defaultNamespace' => '\\SmartPerfTesting\\Infrastructure\\Controller',  // Опционально, для упрощения вызова
        ],
        'readonly' => true,  // Защищает от изменений в runtime
    ],
];
```

### Назначение

- **Регистрация контроллеров**: Указывает Bitrix, где искать классы контроллеров
- **Namespace**: Все контроллеры должны находиться в `Infrastructure\Controller`
- **Readonly**: Флаг `readonly => true` защищает конфигурацию от изменений во время выполнения

### Использование контроллеров

После регистрации контроллеры доступны через AJAX-запросы. Например:

```javascript
// В JavaScript компонента
BX.ajax.runAction('smartperftesting.Auth.identifyUser', {
    data: {
        externalId: userId
    }
});
```

**Формат действия**: `'<module>.<Controller>.<action>'`, где:
- `<module>` — имя модуля (например, `smartperftesting`)
- `<Controller>` — имя контроллера без суффикса `Controller` с заглавной буквы (например, `Auth`)
- `<action>` — имя метода без суффикса `Action` (например, `identifyUserAction` → `identifyUser`)

Соответствующий контроллер должен находиться в:
```
lib/Infrastructure/Controller/Auth.php
```

И иметь метод `identifyUserAction()`.

### Важные замечания

- **Всегда используйте двойные обратные слэши** в namespace: `\\SmartPerfTesting\\...`
- **Контроллеры регистрируются автоматически** при установке модуля
- **Изменения в `.settings.php` требуют переустановки модуля** или очистки кеша Bitrix
- Контроллеры должны наследоваться от `Bitrix\Main\Engine\Controller`

---

## Регистрация классов в автозагрузчике

При создании нового класса в директории `lib/` **обязательно** нужно добавить его в файл `include.php` через метод `Loader::registerAutoLoadClasses()`.

### Правила регистрации

1. **Всегда регистрировать новые классы** — это гарантирует, что класс будет доступен во всем модуле
2. **Группировать по категориям** — для лучшей читаемости:
   - Internal Models
   - Infrastructure
   - Internal Services
   - Internal Access
   - Internal Helper
   - Internal Exception
   - External Libraries

3. **Использовать полное имя класса** с namespace
4. **Указывать относительный путь** от корня модуля

### Пример

```php
// Файл: include.php
use Bitrix\Main\Loader;

Loader::registerAutoLoadClasses(
    'smartperftesting',
    [
        // Internal Models
        'SmartPerfTesting\Internal\Model\TestTable' => 'lib/Internal/Model/TestTable.php',
        
        // Internal Services
        'SmartPerfTesting\Internal\Service\TestService' => 'lib/Internal/Service/TestService.php',
        
        // Internal Helper (новый класс)
        'SmartPerfTesting\Internal\Helper\MyNewHelper' => 'lib/Internal/Helper/MyNewHelper.php',
        
        // ... остальные классы
    ]
);
```

### Важные замечания

- Путь указывается **относительно корня модуля** (без `/local/modules/smartperftesting/`)
- Имя класса должно **точно совпадать** с namespace и именем класса в файле
- Классы сгруппированы по категориям с комментариями для удобства навигации
- Регистрация выполняется автоматически при установке модуля через `include.php`

---

## Добавление таблиц в базу данных

При добавлении новой таблицы в модуль необходимо:

1. **Создать SQL-определение** в `install/db/mysql/install.sql`
2. **Создать ORM-класс** в `lib/Internal/Model/`
3. **Зарегистрировать класс** в `include.php`

### 1. SQL-определение таблицы

Добавьте `CREATE TABLE` в файл `install/db/mysql/install.sql`:

```sql
CREATE TABLE IF NOT EXISTS smart_perf_testing_my_new_table (
    ID INT(11) NOT NULL AUTO_INCREMENT,
    NAME VARCHAR(255) NOT NULL,
    DATE_CREATE DATETIME NOT NULL,
    PRIMARY KEY (ID),
    INDEX IX_MY_TABLE_NAME (NAME)
)
```

### Правила написания SQL

- **Используйте префикс модуля**: `smart_perf_testing_` для всех таблиц
- **Всегда добавляйте PRIMARY KEY**: поле `ID INT(11) NOT NULL AUTO_INCREMENT`
- **Добавляйте индексы**: для полей, используемых в WHERE, JOIN, ORDER BY
  - **Важно**: при написании запросов через ORM всегда проверяйте, что используются индексы
  - При код-ревью проверяйте оптимальность запросов и выборок через API
- **Используйте `IF NOT EXISTS`**: для безопасности при переустановке

### Пример правильной таблицы

```sql
CREATE TABLE IF NOT EXISTS smart_perf_testing_user_preferences (
    ID INT(11) NOT NULL AUTO_INCREMENT,
    EXTERNAL_USER_ID INT(11) NOT NULL,
    PREFERENCE_KEY VARCHAR(100) NOT NULL,
    PREFERENCE_VALUE TEXT NULL,
    DATE_CREATE DATETIME NOT NULL,
    DATE_MODIFY DATETIME NULL,
    PRIMARY KEY (ID),
    UNIQUE INDEX UX_USER_PREFERENCE (EXTERNAL_USER_ID, PREFERENCE_KEY),
    INDEX IX_USER_PREFERENCE_USER (EXTERNAL_USER_ID)
)
```

### 2. Создание ORM-класса

Создайте файл в `lib/Internal/Model/MyNewTable.php`:

```php
<?php

namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\DatetimeField;

/**
 * ORM класс для работы с таблицей smart_perf_testing_my_new_table
 */
class MyNewTable extends DataManager
{
    /**
     * Возвращает имя таблицы в базе данных
     *
     * @return string
     */
    public static function getTableName(): string
    {
        return 'smart_perf_testing_my_new_table';
    }

    /**
     * Возвращает карту полей таблицы
     *
     * @return array
     */
    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            (new StringField('NAME'))
                ->configureRequired(true)
                ->configureSize(255),

            (new DatetimeField('DATE_CREATE'))
                ->configureRequired(true),
        ];
    }
}
```

### 3. Регистрация класса

Добавьте класс в `include.php` (см. раздел [Регистрация классов](#регистрация-классов-в-автозагрузчике)):

```php
'SmartPerfTesting\Internal\Model\MyNewTable' => 'lib/Internal/Model/MyNewTable.php',
```

### Проверка после добавления

1. Переустановите модуль или выполните SQL вручную
2. Убедитесь, что таблица создана в базе данных
3. Проверьте, что класс доступен через автозагрузку: `MyNewTable::getList()`

---

## Локализация

Подробное руководство по локализации см. в [components/LOCALIZATION.md](components/LOCALIZATION.md).

### Краткие правила

1. **Никакого хардкода текстов** — все пользовательские строки должны быть в lang-файлах
2. **Структура lang-файлов**:
   - `lang/ru/class.php` — для класса компонента
   - `templates/.default/lang/ru/template.php` — для шаблона и JS
   - `lang/ru/.parameters.php` — для параметров компонента
3. **В PHP**: `Loc::getMessage('MESSAGE_CODE')`
4. **В JavaScript**: `BX.message('MESSAGE_CODE')` (требуется загрузка фраз ПЕРЕД подключением script.js)
5. **Именование**: `SMART_PERF_TESTING_<COMPONENT>_<CATEGORY>_<NAME>`

### Пример для сервиса

Если нужно добавить языковую фразу в сервис:

1. Создайте/обновите файл `lang/ru/lib/Internal/Service/MyService.php`:

```php
<?php
$MESS['SMART_PERF_TESTING_MY_SERVICE_ERROR_NOT_FOUND'] = 'Запись не найдена';
$MESS['SMART_PERF_TESTING_MY_SERVICE_ERROR_INVALID_PARAMS'] = 'Некорректные параметры';
```

2. Используйте в сервисе:

```php
use Bitrix\Main\Localization\Loc;

// В методе сервиса
throw new \Exception(Loc::getMessage('SMART_PERF_TESTING_MY_SERVICE_ERROR_NOT_FOUND'));
```

---

## Стиль кода и стандарты

### PHP

- **Версия**: PHP 8.1+
- **Стандарт**: PSR-12
- **Современные фичи PHP 8.1**: Используйте современные возможности (enums, readonly properties, match) там, где это улучшает читаемость и типобезопасность
- **Архитектура**:
  - Анализируйте код на нарушения принципов SOLID. Если класс имеет несколько ответственностей (нарушение SRP), предлагайте его разделение
  - Используйте композицию вместо наследования там, где это повышает гибкость кода
  - Разделяйте слои приложения (бизнес-логика, доступ к данным, представление) для обеспечения чистой архитектуры
  - Избегайте статического контекста и глобальных переменных в пользу dependency injection
  - Проектируйте код вокруг доменной модели, а не технических деталей
  - Следуйте принципу "один класс - один файл, одна ответственность"
- **Стиль форматирования**:
  - **Namespaces и импорты**: Один `use` на объявление. Не используйте алиасы (`as`) для разрешения конфликтов имен
  - **Структуры**: Открывающая фигурная скобка для классов и методов на новой строке. Для управляющих конструкций (`if`, `foreach` и т.д.) — также на новой строке
  - **Классы**: Используйте `UpperCamelCase`. `extends` и `implements` на той же строке, что и имя класса
  - **Методы и функции**: Имя в `lowerCamelCase`. Пробел после ключевых слов управляющих конструкций (`if`, `while`), но не после имен функций и методов
  - **Переменные**: Имя в `lowerCamelCase`
  - **Константы**: `UPPER_CASE_WITH_UNDERSCORES`
- **Практики**:
  - **Массивы**: Используйте короткий синтаксис `[]`. В многострочных массивах обязательная запятая в конце
  - **Строки**: Одинарные кавычки для простых строк, двойные для интерполяции
  - **Сравнение**: Используйте строгое сравнение (`===`, `!==`)
  - **Шаблоны (HTML)**: Используйте альтернативный синтаксис для управляющих конструкций (`if: ... endif;`) и короткий тег вывода `<?= ... ?>`
  - **Цепочки вызовов**: При переносе на новую строку оператор `->` должен быть в начале строки
- **Типизация**: строгая типизация аргументов и возвращаемых значений методов, PHPDoc для документирования типов
- **PHPDoc**: обязателен для всех публичных методов и классов
- **Принципы**: применять принципы SOLID и DRY
- **Тестирование**: Проверяйте покрытие тестами. Если добавляется новая бизнес-логика без соответствующих unit-тестов, это должно быть отмечено с рекомендацией добавить тесты

#### Пример правильного форматирования

```php
<?php

namespace SmartPerfTesting\Internal\Service;

use Bitrix\Main\Result;

/**
 * Описание класса
 */
class MyService
{
    /**
     * Описание метода
     *
     * @param int $id ID записи
     * @return Result
     */
    public function getItem(int $id): Result
    {
        $result = new Result();
        
        if ($id <= 0)
        {
            return $result->addError(new Error('Invalid ID'));
        }
        
        // ... логика
        
        return $result;
    }
}
```

### JavaScript

- **Стандарт**: ES6+, придерживаться спецификации Bitrix для JavaScript
- **TypeScript**: не используется
- **Стиль форматирования**:
  - **Переменные**: Используйте `const` и `let` вместо `var`. Создавайте переменные там, где они нужны
  - **Именование**:
    - `camelCase` для функций и переменных, `PascalCase` для классов
    - Избегайте однобуквенных имен. Имена должны быть описательными
    - Не используйте подчеркивание в начале или конце идентификаторов
    - Имена событий должны иметь формат `{Namespace}:{eventName}` (например, `BX.UI.Checkbox:init`)
    - Методы должны начинаться с глагола и следовать camelCase
  - **Функции**:
    - Предпочитайте стрелочные функции `() => {}` для анонимных функций и сохранения контекста
    - Для однострочных стрелочных функций опускайте фигурные скобки и используйте неявный return
    - Для многострочных функций размещайте параметры на отдельных строках с запятой в конце
  - **Строки**: Используйте одинарные кавычки `''` или шаблонные строки `` `${...}` ``
  - **Объекты и массивы**:
    - Используйте литеральный синтаксис `{}` и `[]`. Применяйте оператор spread (`...`)
    - Для многострочных объектов/массивов размещайте каждое свойство на новой строке с запятой в конце
    - Группируйте сокращенные свойства в начале объявлений объектов
    - Цитируйте только свойства, которые являются недопустимыми идентификаторами
  - **Сравнение**: Используйте строгое сравнение (`===` и `!==`)
  - **Структура**:
    - Не определяйте функции в не-функциональных блоках (if, while и т.д.)
    - Всегда используйте фигурные скобки с управляющими операторами, даже для однострочных блоков
    - Размещайте `else` на новой строке после закрывающей скобки блока `if`
  - **Операторы**: Используйте сокращения для булевых типов, но явное сравнение для строк и чисел
  - **Отступы**: Follow the file style; avoid mass reformatting
  - **Точка с запятой**: Всегда используйте точку с запятой в конце операторов
  - **Имена файлов**: Имя файла должно точно соответствовать имени его экспорта по умолчанию
- **Bitrix API**:
  - **DOM**: Используйте `Tag.render` вместо `BX.create` для создания элементов
  - **События**: Используйте `EventEmitter` из `main.core` вместо `BX.onCustomEvent`/`BX.addCustomEvent`
  - **Языковые фразы**: Используйте `Loc.getMessage(...)` или `Tag.message` с шаблонными строками
  - **Асинхронность**: Используйте нативные `Promise` и `async/await` вместо `BX.Promise`. Используйте `Promise.all` для параллельных операций
  - **Импорты**: Всегда импортируйте зависимости из модулей (`import {Type} from 'main.core'`). Не используйте глобальные объекты `BX`
  - **Структура расширений**: Импортируйте только расширения, следующие рекомендуемой структуре
  - **Встроенные скрипты**: Используйте только для инициализации сущностей. Вся логика должна быть в отдельных файлах
  - **Операции с массивами**: Используйте современные методы (`map()`, `filter()`, `reduce()`) вместо устаревших утилит BX
  - **Коллекции**: Используйте нативные `Map`, `Set` вместо кастомных реализаций
  - **Избегайте устаревших функций**: Не используйте `BX.findChild`, `BX.util.array_merge` и т.д.
  - **Приведение типов**: Используйте `String()`, `Number()`, и `Boolean()` для явного приведения типов
- **Vue.js (если используется)**: Vue 3, компонентная архитектура, Pinia для управления состоянием в сложных приложениях, паттерны "умные" и "глупые" компоненты (container/presentational components)

### CSS / HTML

- **Подходы**: Flexbox, Grid Layout, CSS Custom Properties
- **Препроцессоры**: SASS/SCSS (если уже есть в проекте)
- **Именование классов**: Следуйте методологии, похожей на BEM: `module-name-block__element--modifier`
  - `module-name` — префикс модуля (`spt-*` для общих классов шаблона, `.smart-perf-testing-<component-name>-*` для компонентов)
  - `__` (двойное подчеркивание) для разделения блока и элемента
  - `--` (двойной дефис) для модификаторов
- **Селекторы**: Не используйте каскадные селекторы, селекторы по тегам или ID. Привязывайте стили только к классам
- **Свойства**: Используйте сокращенные формы свойств (`margin`, `padding`, `border`)
- **Единицы измерения**: Используйте `px` для размеров
- **Цвета**: Нижний регистр шестнадцатеричного формата (`#fff`)
- **CSS переменные**: Используйте переменные из UI-кита (`var(--ui-...)`)
- **Подключение стилей**: Используется `Bitrix\Main\Page\Asset::getInstance()->addCss()`:
  - В шаблоне сайта: `Asset::getInstance()->addCss('/local/templates/smartperftesting/styles.css')`
  - В шаблоне компонента: `Asset::getInstance()->addCss($templateFolder . '/style.css')`
- **Структура**: Двухуровневая система — общие стили в шаблоне сайта (`/local/templates/smartperftesting/styles.css`), специфичные в компонентах (`templates/.default/style.css`)
- **Документация**: См. [components/CSS_STYLES.md](components/CSS_STYLES.md) — подробное руководство по работе со стилями

### Общие правила форматирования

- **Отступы**: Follow the file style; avoid mass reformatting
- **Длина строки**: Не должна превышать 120 символов
- **Комментарии**: Match the file language (often Russian). Comment only for complex/unclear logic

---

## Архитектурные принципы

### Сервис-ориентированный подход

Модуль использует сервис-ориентированный подход с разделением на слои:
- **Infrastructure** — точки входа (контроллеры, агенты)
- **Public** — публичное API (Provider, Command) для внешних интеграций
- **Internal** — внутренняя логика:
  - **Service/** — бизнес-логика, валидация, сценарии
  - **Model/** — ORM-таблицы
  - **Repository/** — доступ к данным через ORM (если требуется)

**Принцип:** Infrastructure → Public → Internal (только в эту сторону)

### Разделение ответственности

1. **Компонент = Glue-код**:
   - Проверка параметров
   - Передача параметров в сервисы
   - Обработка Result (ошибки/данные)
   - Подключение шаблона

2. **Бизнес-логика в сервисах**:
   - Вся логика находится в `Internal\Service\*`
   - Сервисы не зависят от компонентов

3. **Проверка прав в сервисах**:
   - Методы сервисов автоматически проверяют права через `AccessChecker`
   - Компонент не должен вызывать проверку прав напрямую
   - Компонент только обрабатывает результаты (`Result::getErrors()`)

### Принципы SOLID и DRY

- **Single Responsibility**: каждый класс отвечает за одну задачу
- **Dependency Injection**: зависимости передаются через конструктор или методы (избегайте статических зависимостей)
- **DRY**: избегайте дублирования кода, выносите повторяющуюся логику в отдельные методы, классы или трейты
- **Инкапсуляция**: скрывайте внутренние детали реализации классов, предоставляйте только необходимые публичные методы
- **Loose Coupling**: минимизируйте связность классов, чтобы изменения в одном классе минимально влияли на другие
- **Переиспользование**: используйте интерфейсы и абстрактные классы для определения контрактов, применяйте наследование и полиморфизм

### ORM вместо SQL

- **По умолчанию используйте ORM/Bitrix API**. Прямой SQL допустим только по веской причине (атомарные операции, отсутствие ORM-эквивалента, критическая производительность) и должен быть локализован, минимален и обоснован в код-ревью.
- Для таблиц модуля используйте ORM (`*Table`): `::query()` (приоритет), `getList()`, `getById()`, `add()`, `update()`, `delete()`.
- Для стандартных таблиц Bitrix используйте классы API (`CUser`, `CGroup`, `CFile` и т.д.) и их методы (`GetList()`, `Add()`, `Update()`, `Delete()`).
- **Пример допустимого исключения**: атомарное обновление токена в `AuthService` реализовано через `$connection->queryExecute()`.
- **Батч-операции**: по возможности объединяйте запросы в батч для повышения производительности.
- ORM и API Bitrix обеспечивают защиту от SQL-инъекций автоматически.
- **Документация**: 
  - ORM: https://dev.1c-bitrix.ru/learning/course/index.php?COURSE_ID=43&CHAPTER_ID=05748
  - ORM операции: https://docs.1c-bitrix.ru/pages/orm/entity-operations.html

### Работа с EXTERNAL_ID пользователей

**ВАЖНО**: В таблице `smart_perf_testing_attempt` поле `EXTERNAL_USER_ID` может хранить либо `ID` из таблицы `smart_perf_testing_external_user`, либо `EXTERNAL_ID`. Для правильной идентификации пользователя **всегда** используйте `EXTERNAL_ID` из таблицы `external_user`.

#### Использование специальных методов AttemptTable

Для работы с попытками и правильной идентификацией пользователей используйте специальные методы:

**1. `getByIdWithExternalUser(int $id)`** — получает попытку по ID с автоматическим JOIN данных внешнего пользователя:

```php
$attempt = AttemptTable::getByIdWithExternalUser($attemptId)->fetch();
// В результате будет доступно:
// - $attempt['EXTERNAL_USER_EXTERNAL_ID'] — правильный EXTERNAL_ID пользователя
// - $attempt['EXTERNAL_USER_NAME'] — имя пользователя
// - $attempt['EXTERNAL_USER_LAST_NAME'] — фамилия пользователя
// - $attempt['EXTERNAL_USER_EMAIL'] — email пользователя
```

**2. `getListWithExternalUser(array $params)`** — получает список попыток с автоматическим JOIN:

```php
$attempts = AttemptTable::getListWithExternalUser([
    'filter' => ['TEST_ID' => $testId],
    'order' => ['DATE_START' => 'DESC'],
    'limit' => 10
]);

while ($attempt = $attempts->fetch())
{
    // В каждой попытке будет доступен EXTERNAL_USER_EXTERNAL_ID
    $externalId = $attempt['EXTERNAL_USER_EXTERNAL_ID'];
}
```

**3. `getExternalUserId($attempt)`** — вспомогательный метод для получения `EXTERNAL_ID` из попытки:

```php
// Можно передать массив попытки
$externalId = AttemptTable::getExternalUserId($attempt);

// Или ID попытки (метод сам получит данные)
$externalId = AttemptTable::getExternalUserId($attemptId);
```

#### Правила работы с EXTERNAL_ID

1. **Всегда используйте `EXTERNAL_ID` для идентификации пользователей**, а не `ID` из таблицы `external_user`
2. **Для фильтрации по пользователю** используйте `EXTERNAL_USER.EXTERNAL_ID` в фильтрах:
   ```php
   $filter = ['EXTERNAL_USER.EXTERNAL_ID' => $currentExternalUserId];
   ```
3. **Для проверки доступа** используйте `getExternalUserId()`:
   ```php
   $attemptExternalId = AttemptTable::getExternalUserId($attempt);
   if ($attemptExternalId !== $currentExternalUserId) {
       // Доступ запрещен
   }
   ```
4. **При создании попытки** сохраняйте `EXTERNAL_ID` в поле `EXTERNAL_USER_ID` (не `ID` из таблицы `external_user`)

#### Примеры неправильного использования

```php
// ❌ НЕПРАВИЛЬНО: прямое сравнение EXTERNAL_USER_ID
if ($attempt['EXTERNAL_USER_ID'] !== $currentExternalUserId) {
    // Может не сработать, если EXTERNAL_USER_ID хранит ID, а не EXTERNAL_ID
}

// ❌ НЕПРАВИЛЬНО: фильтрация по EXTERNAL_USER_ID без JOIN
$filter = ['EXTERNAL_USER_ID' => $currentExternalUserId];
// Может не найти записи, если EXTERNAL_USER_ID хранит ID
```

#### Примеры правильного использования

```php
// ✅ ПРАВИЛЬНО: использование getByIdWithExternalUser
$attempt = AttemptTable::getByIdWithExternalUser($attemptId)->fetch();
$externalId = $attempt['EXTERNAL_USER_EXTERNAL_ID'];

// ✅ ПРАВИЛЬНО: использование getExternalUserId
$externalId = AttemptTable::getExternalUserId($attempt);

// ✅ ПРАВИЛЬНО: фильтрация через JOIN
$filter = ['EXTERNAL_USER.EXTERNAL_ID' => $currentExternalUserId];

// ✅ ПРАВИЛЬНО: использование getListWithExternalUser
$attempts = AttemptTable::getListWithExternalUser([
    'filter' => ['EXTERNAL_USER.EXTERNAL_ID' => $currentExternalUserId]
]);
```

#### Модели с поддержкой методов для работы с EXTERNAL_ID

Следующие модели имеют методы `getByIdWithExternalUser()`, `getListWithExternalUser()` и `getExternalUserId()`:

1. **AttemptTable** — попытки прохождения тестов
2. **UserTestQuotaTable** — квоты пользователей на прохождение тестов
3. **QuotaResetLogTable** — логи сброса квот

**Примечание**: В `UserTestQuotaTable` и `QuotaResetLogTable` поле `EXTERNAL_USER_ID` хранит `ID` из таблицы `external_user`, а не `EXTERNAL_ID`. Методы `getByIdWithExternalUser()` и `getListWithExternalUser()` автоматически получают правильный `EXTERNAL_ID` через JOIN.

**Пример использования для квот:**

```php
// Получение квоты с данными пользователя
$quota = UserTestQuotaTable::getByIdWithExternalUser($quotaId)->fetch();
$externalId = $quota['EXTERNAL_USER_EXTERNAL_ID'];

// Получение EXTERNAL_ID из квоты
$externalId = UserTestQuotaTable::getExternalUserId($quota);

// Фильтрация квот по EXTERNAL_ID пользователя
$quotas = UserTestQuotaTable::getListWithExternalUser([
    'filter' => ['EXTERNAL_USER.EXTERNAL_ID' => $currentExternalUserId]
]);
```

### Использование Bitrix API

- **Всегда предпочитайте Bitrix API** вместо прямых SQL-запросов
- **Проверка подключения модулей**: перед использованием функций модуля всегда проверяйте подключение через `\Bitrix\Main\Loader::includeModule('module.name')`
- **Внутреннее API vs REST API**: для внутреннего использования всегда предпочитайте внутреннее API Bitrix Framework перед REST API (REST API предназначен для внешних интеграций)

### Обработка ошибок

- Используйте исключения (`try-catch`) для обработки ошибок, а не коды возврата
- Создавайте собственные классы исключений в `Internal\Exception\*`
- Всегда логируйте критические ошибки через `Logger::log()`

### Кеширование

- **Активно используйте API кеширования Bitrix** (`Bitrix\Main\Data\Cache`) для снижения нагрузки на базу данных в публичной части сайта
- Кешируйте результаты запросов, которые редко изменяются (списки тестов, настройки модуля и т.д.)

---

## Безопасность

### Основные принципы

1. **Никогда не доверяй клиенту** — все данные с клиента считаются потенциально вредоносными
2. **ID пользователя только из сессии** — никогда не принимайте `userId` или `externalUserId` с клиента
3. **Валидация на каждом шаге** — проверяйте права доступа перед каждой операцией
4. **Логирование** — записывайте подозрительную активность в `/upload/smartperftesting/security.log`

### AJAX-методы

При создании новых AJAX-методов в компонентах:

- [ ] ID пользователя берется из `Application::getInstance()->getSession()->get('SMART_PERF_TESTING_EXTERNAL_USER_ID')` или через `AccessChecker::getExternalUserId()`
- [ ] НЕ передается `externalUserId` с клиента
- [ ] Используется `validateAttemptAccess()` для проверки attemptId (если применимо)
- [ ] Административные методы проверяют `AccessChecker::isAdmin()`
- [ ] Используются фильтры `Authentication` и `Csrf` для защиты
- [ ] Все входные данные валидируются и санитизируются
- [ ] Чувствительные операции логируются

Подробнее см. [SECURITY_SUMMARY.md](SECURITY_SUMMARY_2024-12-23.md).

---

## Чек-лист для добавления новой функциональности

При добавлении новой функциональности проверьте:

### Архитектурная валидация

- [ ] Бизнес-логика размещена в `Internal/Service/`, а не в компонентах/контроллерах
- [ ] Соблюден принцип Infrastructure → Public → Internal
- [ ] Нет прямого доступа к БД (используется ORM)
- [ ] Проверка прав реализована в сервисах, а не в компонентах
- [ ] Валидация входных данных реализована

### Backend

- [ ] Создан класс в `lib/` (Service, Model, Helper и т.д.)
- [ ] Класс зарегистрирован в `include.php`
- [ ] Добавлены языковые фразы (если нужны)
- [ ] Созданы/обновлены ORM-классы для таблиц (если нужны)
- [ ] SQL-таблицы добавлены в `install.sql` (если нужны)
- [ ] Добавлены индексы для производительности
- [ ] Код соответствует PSR-12 и спецификациям Bitrix
- [ ] Добавлен PHPDoc
- [ ] Проверка прав реализована (если требуется)

### Frontend

- [ ] JavaScript следует стандартам ES6+
- [ ] Используются библиотеки Bitrix (Core.js, UI Library)
- [ ] Локализация для JS-сообщений добавлена
- [ ] Фразы загружаются ПЕРЕД подключением script.js

### Документация

- [ ] Обновлена документация компонента (если изменен компонент)
- [ ] Добавлена запись в CHANGELOG.md
- [ ] Обновлен README.md (если изменилась структура/API)

### Тестирование

- [ ] Функциональность протестирована вручную
- [ ] Добавлены/обновлены dev-скрипты для тестирования (если применимо)
- [ ] Код написан так, чтобы его можно было легко покрыть модульными тестами (избегайте статических зависимостей и глобальных переменных)

### Код-ревью

- [ ] Проведено самостоятельное код-ревью перед отправкой изменений
- [ ] Проверена оптимальность запросов и выборок через API (используются ли индексы)
- [ ] Учтены замечания коллег и внесены необходимые правки по итогам ревью

---

**Последнее обновление**: 2026-01-22


