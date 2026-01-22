<?php
namespace SmartPerfTesting\Internal\Exception;

use Bitrix\Main\SystemException;

/**
 * Исключение, связанное с проблемами аутентификации.
 */
class AuthException extends SystemException
{
    public const ERROR_CODE_USER_NOT_FOUND = 100;
}
