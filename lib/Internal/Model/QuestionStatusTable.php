<?php
namespace SmartPerfTesting\Internal\Model;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Query\Join;

/**
 * ORM-класс для работы с таблицей статусов вопросов в попытке прохождения теста.
 *
 * Таблица хранит метаданные о статусе каждого вопроса в попытке:
 * - Статус вопроса (NOT_STARTED, IN_PROGRESS, SKIPPED, ANSWERED, FAILED)
 * - Количество использованных попыток
 * - Даты начала и завершения ответа на вопрос
 */
class QuestionStatusTable extends DataManager
{
    /**
     * Возвращает имя таблицы в БД.
     *
     * @return string
     */
    public static function getTableName()
    {
        return 'smart_perf_testing_question_status';
    }

    /**
     * Возвращает карту полей таблицы.
     *
     * @return array
     */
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
            new IntegerField(
                'SORT_ORDER',
                [
                    'default_value' => 0,
                    'title' => 'Порядок вопроса в попытке'
                ]
            ),
            new StringField(
                'STATUS',
                [
                    'default_value' => 'NOT_STARTED',
                    'title' => 'Статус вопроса'
                    // NOT_STARTED - вопрос не открывался
                    // IN_PROGRESS - вопрос открыт, пользователь на нем сейчас
                    // SKIPPED - вопрос был открыт, но пропущен (можно вернуться)
                    // ANSWERED - отвечен (верно/неверно определяется по user_answer.IS_CORRECT)
                    // FAILED - исчерпал попытки, недоступен для дальнейших ответов
                ]
            ),
            new IntegerField(
                'ATTEMPTS_COUNT',
                [
                    'default_value' => 0,
                    'title' => 'Количество использованных попыток'
                ]
            ),
            new DatetimeField(
                'DATE_START',
                [
                    'title' => 'Дата начала ответа на вопрос'
                ]
            ),
            new DatetimeField(
                'DATE_ANSWER',
                [
                    'title' => 'Дата завершения ответа на вопрос'
                ]
            ),
        ];
    }

    /**
     * Получает статус вопроса по ID попытки и ID вопроса.
     *
     * @param int $attemptId ID попытки
     * @param int $questionId ID вопроса
     * @return array|false Массив с данными статуса или false, если не найдено
     */
    public static function getByAttemptAndQuestion($attemptId, $questionId)
    {
        return self::getList([
            'filter' => [
                'ATTEMPT_ID' => $attemptId,
                'QUESTION_ID' => $questionId
            ],
            'limit' => 1
        ])->fetch();
    }

    /**
     * Получает все статусы вопросов для попытки, отсортированные по SORT вопроса.
     *
     * @param int $attemptId ID попытки
     * @return array Массив статусов вопросов
     */
    public static function getAllByAttempt($attemptId)
    {
        return self::getList([
            'filter' => ['ATTEMPT_ID' => $attemptId],
            'select' => ['*', 'QUESTION_SORT' => 'QUESTION.SORT'],
            'order' => ['SORT_ORDER' => 'ASC', 'QUESTION_ID' => 'ASC']
        ])->fetchAll();
    }
}

