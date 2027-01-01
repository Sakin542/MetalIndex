<?php

namespace App\Services\Units;

use App\Exceptions\ApiException;

/** A conversion that would be wrong. The code says which rule it breaks. */
class UnitRefused extends ApiException
{
    public function __construct(string $code, string $message)
    {
        parent::__construct($message, 422, errorCode: $code);
    }
}
