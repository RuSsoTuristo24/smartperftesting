<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\Type\DateTime;

/**
 * Таблица квот пользователей на прохождение тестов.
 * 
 * Хранит информацию о количестве использованных попыток каждого пользователя
 * для каждого теста.
 */
class UserTestQuotaTable extends DataManager
{
    /**
     * @return string
     */
    public static function getTableName()
    {
        return 'smart_perf_testing_user_test_quota';
    }

    /**
     * @return array
     */
    public static function getMap()
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new IntegerField('TEST_ID'))
                ->configureRequired(),

            (new IntegerField('EXTERNAL_USER_ID'))
                ->configureRequired(),

            (new IntegerField('ATTEMPTS_USED'))
                ->configureRequired()
                ->configureDefaultValue(0),

            (new DatetimeField('LAST_ATTEMPT_DATE')),

            (new DatetimeField('NEXT_RESET_DATE')),

            (new DatetimeField('DATE_CREATE'))
                ->configureRequired()
                ->configureDefaultValue(function() {
                    return new DateTime();
                }),

            (new DatetimeField('DATE_MODIFY'))
                ->configureRequired()
                ->configureDefaultValue(function() {
                    return new DateTime();
                }),

            // Связь с тестом
            (new Reference(
                'TEST',
                TestTable::class,
                Join::on('this.TEST_ID', 'ref.ID')
            )),

            // Связь с внешним пользователем
            // ВАЖНО: EXTERNAL_USER_ID хранит ID из таблицы external_user, но для правильной идентификации
            // используем JOIN по ID (так как в этой таблице хранится именно ID, а не EXTERNAL_ID)
            (new Reference(
                'EXTERNAL_USER',
                ExternalUserTable::class,
                Join::on('this.EXTERNAL_USER_ID', 'ref.ID')
            )),
        ];
    }

    /**
     * Получает квоту по ID с автоматическим JOIN данных внешнего пользователя.
     * Автоматически добавляет EXTERNAL_USER.EXTERNAL_ID в результат для правильной идентификации пользователя.
     *
     * ВАЖНО: EXTERNAL_USER_ID в таблице хранит ID из таблицы external_user,
     * а не EXTERNAL_ID. Этот метод гарантирует получение правильного EXTERNAL_ID через JOIN.
     *
     * @param int $id ID квоты
     * @return \Bitrix\Main\ORM\Query\Result|false
     */
    public static function getByIdWithExternalUser(int $id)
    {
        return static::query()
            ->addSelect('*')
            ->addSelect('EXTERNAL_USER.EXTERNAL_ID', 'EXTERNAL_USER_EXTERNAL_ID')
            ->addSelect('EXTERNAL_USER.NAME', 'EXTERNAL_USER_NAME')
            ->addSelect('EXTERNAL_USER.LAST_NAME', 'EXTERNAL_USER_LAST_NAME')
            ->addSelect('EXTERNAL_USER.EMAIL', 'EXTERNAL_USER_EMAIL')
            ->where('ID', $id)
            ->exec();
    }

    /**
     * Получает список квот с автоматическим JOIN данных внешнего пользователя.
     * Автоматически добавляет EXTERNAL_USER.EXTERNAL_ID в результат для правильной идентификации пользователя.
     *
     * ВАЖНО: EXTERNAL_USER_ID в таблице хранит ID из таблицы external_user,
     * а не EXTERNAL_ID. Этот метод гарантирует получение правильного EXTERNAL_ID через JOIN.
     *
     * @param array $params Параметры запроса (filter, select, order, limit и т.д.)
     * @return \Bitrix\Main\ORM\Query\Result
     */
    public static function getListWithExternalUser(array $params = [])
    {
        $query = static::query();

        // Автоматически добавляем EXTERNAL_USER данные в select
        $select = $params['select'] ?? ['*'];
        
        // Если select не указан или содержит '*', добавляем все поля + EXTERNAL_USER данные
        if (empty($params['select']) || in_array('*', $select))
        {
            $query->addSelect('*');
        }
        else
        {
            // Если select указан явно, добавляем только запрошенные поля
            foreach ($select as $field)
            {
                $query->addSelect($field);
            }
        }

        // Всегда добавляем EXTERNAL_USER.EXTERNAL_ID для правильной идентификации
        $query->addSelect('EXTERNAL_USER.EXTERNAL_ID', 'EXTERNAL_USER_EXTERNAL_ID');

        // Добавляем другие полезные поля EXTERNAL_USER, если они не были явно исключены
        if (empty($params['select']) || in_array('*', $select) || in_array('EXTERNAL_USER.NAME', $select))
        {
            $query->addSelect('EXTERNAL_USER.NAME', 'EXTERNAL_USER_NAME');
        }
        if (empty($params['select']) || in_array('*', $select) || in_array('EXTERNAL_USER.LAST_NAME', $select))
        {
            $query->addSelect('EXTERNAL_USER.LAST_NAME', 'EXTERNAL_USER_LAST_NAME');
        }
        if (empty($params['select']) || in_array('*', $select) || in_array('EXTERNAL_USER.EMAIL', $select))
        {
            $query->addSelect('EXTERNAL_USER.EMAIL', 'EXTERNAL_USER_EMAIL');
        }

        // Применяем фильтры
        if (!empty($params['filter']))
        {
            foreach ($params['filter'] as $key => $value)
            {
                if (strpos($key, '%') === 0)
                {
                    $query->whereLike(substr($key, 1), $value);
                }
                elseif (strpos($key, '>=') === 0)
                {
                    $query->where(substr($key, 2), '>=', $value);
                }
                elseif (strpos($key, '<=') === 0)
                {
                    $query->where(substr($key, 2), '<=', $value);
                }
                elseif (strpos($key, '@') === 0)
                {
                    // Фильтр @FIELD означает IN (массив значений)
                    if (is_array($value))
                    {
                        $query->whereIn(substr($key, 1), $value);
                    }
                    else
                    {
                        $query->where(substr($key, 1), $value);
                    }
                }
                else
                {
                    $query->where($key, $value);
                }
            }
        }

        // Применяем сортировку
        if (!empty($params['order']))
        {
            foreach ($params['order'] as $field => $direction)
            {
                $query->addOrder($field, $direction);
            }
        }

        // Применяем лимит
        if (!empty($params['limit']))
        {
            $query->setLimit($params['limit']);
        }

        // Применяем offset
        if (!empty($params['offset']))
        {
            $query->setOffset($params['offset']);
        }

        return $query->exec();
    }

    /**
     * Получает EXTERNAL_ID пользователя из квоты.
     * Работает как с результатами getByIdWithExternalUser/getListWithExternalUser,
     * так и с обычными результатами (делает дополнительный запрос при необходимости).
     *
     * @param array|int $quota Массив данных квоты или ID квоты
     * @return int|null EXTERNAL_ID пользователя или null, если не найден
     */
    public static function getExternalUserId($quota): ?int
    {
        // Если передан ID, получаем квоту
        if (is_int($quota))
        {
            $quota = static::getByIdWithExternalUser($quota)->fetch();
            if (!$quota)
            {
                return null;
            }
        }

        // Если в результате уже есть EXTERNAL_USER_EXTERNAL_ID (из JOIN), используем его
        if (!empty($quota['EXTERNAL_USER_EXTERNAL_ID']))
        {
            return (int)$quota['EXTERNAL_USER_EXTERNAL_ID'];
        }

        // Если EXTERNAL_USER_ID есть, но EXTERNAL_ID нет, получаем его из таблицы external_user
        if (!empty($quota['EXTERNAL_USER_ID']))
        {
            $externalUser = ExternalUserTable::getList([
                'filter' => ['ID' => $quota['EXTERNAL_USER_ID']],
                'select' => ['EXTERNAL_ID'],
                'limit' => 1
            ])->fetch();

            if ($externalUser)
            {
                return (int)$externalUser['EXTERNAL_ID'];
            }
        }

        return null;
    }
}

