<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;
use Bitrix\Main\Type\DateTime;

class ExternalUserTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_external_user';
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

            (new IntegerField('BITRIX_USER_ID'))
                ->configureTitle('ID пользователя Bitrix'),

            (new StringField('NAME'))
                ->configureRequired(true)
                ->configureSize(255)
                ->configureTitle('Имя'),

            (new StringField('LAST_NAME'))
                ->configureRequired(true)
                ->configureSize(255)
                ->configureTitle('Фамилия'),

            (new StringField('EMAIL'))
                ->configureSize(255)
                ->configureTitle('Email'),

            (new StringField('WORK_POSITION'))
                ->configureSize(255)
                ->configureTitle('Должность'),

            (new StringField('WORK_DEPARTMENT'))
                ->configureSize(255)
                ->configureTitle('Подразделение'),

            (new DatetimeField('DATE_CREATE'))
                ->configureRequired(true)
                ->configureDefaultValue(function()
                {
                    return new DateTime();
                })
                ->configureTitle('Дата создания'),

            (new DatetimeField('DATE_UPDATE'))
                ->configureTitle('Дата обновления'),
        ];
    }
}

