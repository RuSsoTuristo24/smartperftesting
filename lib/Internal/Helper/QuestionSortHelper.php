<?php
namespace SmartPerfTesting\Internal\Helper;

use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Entity\ExpressionField;
use SmartPerfTesting\Internal\Model\QuestionTable;

/**
 * Helper класс для работы с сортировкой вопросов.
 */
class QuestionSortHelper
{
    /**
     * Возвращает максимальное значение сортировки среди вопросов для указанного теста.
     *
     * @param int $testId ID теста
     *
     * @return int Максимальное значение сортировки или 0, если вопросов нет
     */
    public static function getMaxSort(int $testId): int
    {
        $maxSort = QuestionTable::getList([
            'filter' => ['TEST_ID' => $testId],
            'select' => ['MAX_SORT' => new ExpressionField('MAX_SORT', 'MAX(%s)', 'SORT')],
            'limit' => 1,
        ])->fetch();

        return (int)($maxSort['MAX_SORT'] ?? 0);
    }

    /**
     * Обновляет сортировку вопросов для указанного теста.
     *
     * @param int $testId ID теста
     * @param array $questionIds Массив ID вопросов в новом порядке
     *
     * @return Result
     */
    public static function updateSort(int $testId, array $questionIds): Result
    {
        $result = new Result();

        $sort = 100;
        foreach ($questionIds as $questionId)
        {
            $updateResult = QuestionTable::update((int)$questionId, ['SORT' => $sort]);
            if (!$updateResult->isSuccess())
            {
                foreach ($updateResult->getErrors() as $error)
                {
                    $result->addError($error);
                }

                return $result;
            }
            $sort += 100;
        }

        return $result;
    }

    /**
     * Вычисляет следующий SORT для нового вопроса в тесте.
     *
     * @param int $testId ID теста
     *
     * @return int Следующий SORT (максимальный + 100)
     */
    public static function getNextSort(int $testId): int
    {
        return self::getMaxSort($testId) + 100;
    }
}

