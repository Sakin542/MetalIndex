<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A WGS 84 latitude in decimal degrees: -90 to 90. */
class Latitude implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || (float) $value < -90 || (float) $value > 90) {
            $fail('The :attribute must be a latitude between -90 and 90 decimal degrees.');
        }
    }
}
