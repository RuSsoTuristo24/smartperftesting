<?php
namespace SmartPerfTesting\Public\Command;

use SmartPerfTesting\Internal\Model\ExternalUserTable;
use Bitrix\Main\Result;

class SaveManualUserDataCommand
{
    private $externalId;
    private $name;
    private $lastName;
    private $email;
    private $testId;

    public function __construct(string $externalId, string $name, string $lastName, string $email = '', int $testId)
    {
        $this->externalId = $externalId;
        $this->name = $name;
        $this->lastName = $lastName;
        $this->email = $email;
        $this->testId = $testId;
    }

    public function execute(): Result
    {
        $result = new Result();
        // Прямая работа с моделью
        $addResult = ExternalUserTable::add([
            'EXTERNAL_ID' => $this->externalId,
            'NAME' => $this->name,
            'LAST_NAME' => $this->lastName,
            'EMAIL' => $this->email,
            'TEST_ID' => $this->testId,
        ]);

        if (!$addResult->isSuccess())
        {
            $result->addErrors($addResult->getErrors());
        }

        return $result;
    }
}
