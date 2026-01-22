<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\BooleanField;

class AuthCodeTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_auth_code';
    }

    public static function getMap()
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true)
                ->configureTitle('ID'),

            (new IntegerField('EXTERNAL_ID'))
                ->configureRequired(true)
                ->configureTitle('Внешний ID пользователя'),

            (new StringField('CODE'))
                ->configureRequired(true)
                ->configureSize(64)
                ->configureTitle('Код авторизации или токен'),

            (new DatetimeField('DATE_CREATE'))
                ->configureRequired(true)
                ->configureTitle('Дата создания'),

            (new DatetimeField('DATE_EXPIRE'))
                ->configureRequired(true)
                ->configureTitle('Дата истечения'),

            new BooleanField(
                'IS_USED',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Использован',
                ]
            ),

            (new StringField('TYPE'))
                ->configureRequired(true)
                ->configureSize(30)
                ->configureDefaultValue('AUTH_CODE')
                ->configureTitle('Тип записи'),
        ];
    }
}
