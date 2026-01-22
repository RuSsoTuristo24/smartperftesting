<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;

class OptionTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_option';
    }

    public static function getMap()
    {
        return [
            new IntegerField(
                'ID',
                [
                    'primary' => true,
                    'autocomplete' => true,
                    'title' => 'ID'
                ]
            ),
            new IntegerField(
                'QUESTION_ID',
                [
                    'required' => true,
                    'title' => 'ID Вопроса'
                ]
            ),
            new Reference(
                'QUESTION',
                QuestionTable::class,
                Join::on('this.QUESTION_ID', 'ref.ID')
            ),
            new StringField(
                'TEXT',
                [
                    'required' => true,
                    'title' => 'Текст варианта ответа'
                ]
            ),
            new BooleanField(
                'IS_CORRECT',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Верный ответ'
                ]
            ),
            new IntegerField(
                'SORT',
                [
                    'default_value' => 500,
                    'title' => 'Сортировка'
                ]
            ),
        ];
    }
}

