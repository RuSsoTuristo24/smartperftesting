<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;

class QuestionTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_question';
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
                'TEST_ID',
                [
                    'required' => true,
                    'title' => 'ID Теста'
                ]
            ),
            new Reference(
                'TEST',
                TestTable::class,
                Join::on('this.TEST_ID', 'ref.ID')
            ),
            new TextField(
                'TEXT',
                [
                    'required' => true,
                    'title' => 'Текст вопроса'
                ]
            ),
            new StringField(
                'TYPE',
                [
                    'required' => true,
                    'default_value' => 'SINGLE',
                    'validation' => function() {
                        return [
                            new LengthValidator(null, 20),
                        ];
                    },
                    'title' => 'Тип вопроса' // SINGLE - одиночный выбор, MULTI - множественный, FREE - свободный ввод
                ]
            ),
            // Ссылка на файл (скриншот)
            new IntegerField(
                'IMAGE_ID',
                [
                    'title' => 'Изображение'
                ]
            ),
            new TextField(
                'REFERENCE_ANSWER',
                [
                    'title' => 'Эталонный ответ (для AI)'
                ]
            ),
            new TextField(
                'VALIDATION_RULES', // Новое название поля
                [
                    'title' => 'Критерии проверки для вопроса (для AI)'
                ]
            ),
            new IntegerField(
                'SORT',
                [
                    'default_value' => 500,
                    'title' => 'Сортировка'
                ]
            ),
            new IntegerField(
                'POINTS',
                [
                    'default_value' => 1,
                    'title' => 'Баллы за вопрос'
                ]
            ),
            new BooleanField(
                'IS_REQUIRED',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Обязательный вопрос'
                ]
            ),
        ];
    }
}
