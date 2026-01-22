<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;

class UserAnswerTable extends DataManager
{
    public static function getTableName()
    {
        return 'smart_perf_testing_user_answer';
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
                'ATTEMPT_ID',
                [
                    'required' => true,
                    'title' => 'ID Попытки'
                ]
            ),
            new Reference(
                'ATTEMPT',
                AttemptTable::class,
                Join::on('this.ATTEMPT_ID', 'ref.ID')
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
            // Если выбран вариант ответа (для тестов с вариантами)
            new IntegerField(
                'OPTION_ID',
                [
                    'title' => 'Выбранный вариант ответа'
                ]
            ),
            // Если свободный ввод
            new TextField(
                'USER_TEXT',
                [
                    'title' => 'Ответ пользователя (текст)'
                ]
            ),
            new BooleanField(
                'IS_CORRECT',
                [
                    'values' => ['N', 'Y'],
                    'default_value' => 'N',
                    'title' => 'Ответ верен'
                ]
            ),
            // Комментарий AI
            new TextField(
                'AI_COMMENT',
                [
                    'title' => 'Комментарий AI (для пользователя)'
                ]
            ),
            new TextField(
                'ADMIN_AI_COMMENT',
                [
                    'title' => 'Комментарий AI (для администратора)'
                ]
            ),
        ];
    }
}

