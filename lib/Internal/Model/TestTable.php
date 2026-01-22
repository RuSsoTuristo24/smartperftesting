<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\Type\DateTime;

class TestTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_test';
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
            new StringField(
                'NAME',
                [
                    'required' => true,
                    'title' => 'Название теста'
                ]
            ),
            new TextField(
                'DESCRIPTION',
                [
                    'title' => 'Описание'
                ]
            ),
            new BooleanField(
                'ACTIVE',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'Y',
                    'title' => 'Активность'
                ]
            ),
            new DatetimeField(
                'DATE_CREATE',
                [
                    'default_value' => function()
                    {
                        return new DateTime();
                    },
                    'title' => 'Дата создания'
                ]
            ),
            new IntegerField(
                'PASSING_SCORE',
                [
                    'default_value' => 70,
                    'title' => 'Проходной балл (%)'
                ]
            ),
            new IntegerField(
                'DURATION',
                [
                    'default_value' => 3,
                    'title' => 'Длительность теста (минут)'
                ]
            ),
            new IntegerField(
                'QUESTIONS_LIMIT',
                [
                    'default_value' => 0,
                    'title' => 'Количество вопросов для показа (0 = все)'
                ]
            ),
            new BooleanField(
                'RANDOMIZE_QUESTIONS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Случайный порядок вопросов'
                ]
            ),
            new BooleanField(
                'RANDOMIZE_OPTIONS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Случайный порядок вариантов ответа'
                ]
            ),
            new IntegerField(
                'ALLOWED_INCORRECT_ATTEMPTS',
                [
                    'default_value' => 3,
                    'title' => 'Количество возможных неправильных ответов'
                ]
            ),
            new BooleanField(
                'UNLIMITED_FREE_ATTEMPTS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Безлимитные попытки для FREE-вопросов'
                ]
            ),
            new BooleanField(
                'ALLOW_OVERDUE_WITH_PENALTY',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Разрешить просрочку с штрафом'
                ]
            ),
            new BooleanField(
                'SHOW_AI_COMMENTS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'Y',
                    'title' => 'Выводить комментарии AI'
                ]
            ),
            new BooleanField(
                'SHOW_AI_COMMENTS_IN_RESULTS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'Y',
                    'title' => 'Выводить комментарии AI в результатах'
                ]
            ),
            new BooleanField(
                'SHOW_USER_ANSWERS',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'Y',
                    'title' => 'Показывать ответы пользователя в результатах'
                ]
            ),
            new BooleanField(
                'SAVE_ADMIN_AI_COMMENT',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Сохранять комментарии AI для администратора'
                ]
            ),
            new IntegerField(
                'MAX_ATTEMPTS',
                [
                    'default_value' => 0,
                    'title' => 'Максимальное количество попыток (0 = неограниченно)'
                ]
            ),
            new IntegerField(
                'RESET_ATTEMPTS_PERIOD',
                [
                    'default_value' => 0,
                    'title' => 'Период обнуления попыток в днях (0 = не обнулять)'
                ]
            ),
        ];
    }
}

