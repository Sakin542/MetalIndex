<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A WGS 84 longitude in decimal degrees: -180 to 180. */
class Longitude implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || (float) $value < -180 || (float) $value > 180) {
            $fail('The :attribute must be a longitude between -180 and 180 decimal degrees.');
        }
    }
}
