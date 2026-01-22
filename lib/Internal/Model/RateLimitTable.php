<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;

/**
 * ORM-таблица для Rate Limiting.
 * Хранит информацию о попытках выполнения действий для защиты от brute-force атак.
 *
 * @package SmartPerfTesting\Internal\Model
 */
class RateLimitTable extends DataManager
{
    /**
     * Возвращает имя таблицы в БД.
     *
     * @return string
     */
    public static function getTableName(): string
    {
        return 'smart_perf_testing_rate_limit';
    }

    /**
     * Возвращает карту полей таблицы.
     *
     * @return array
     */
    public static function getMap(): array
    {
        return [
            new IntegerField('ID', [
                'primary' => true,
                'autocomplete' => true,
            ]),
            new StringField('IP_ADDRESS', [
                'required' => true,
                'validation' => function () {
                    return [
                        new LengthValidator(1, 45),
                    ];
                },
            ]),
            new StringField('ACTION_TYPE', [
                'required' => true,
                'validation' => function () {
                    return [
                        new LengthValidator(1, 30),
                    ];
                },
            ]),
            new IntegerField('ATTEMPTS_COUNT', [
                'required' => true,
                'default_value' => 1,
            ]),
            new DatetimeField('WINDOW_START', [
                'required' => true,
            ]),
            new DatetimeField('LAST_ATTEMPT', [
                'required' => true,
            ]),
        ];
    }
}
