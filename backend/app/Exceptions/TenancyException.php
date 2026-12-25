<?php

namespace App\Exceptions;

use LogicException;

/**
 * Code touched data of organizations in a way it must not: without a current
 * organization, or by moving a record to another one. Always a mistake in the program,
 * so clients get the general 500 answer and the details go to the log.
 */
class TenancyException extends LogicException
{
    public static function notSet(string $model): self
    {
        return new self(class_basename($model).' was used without a current organization.');
    }
}
