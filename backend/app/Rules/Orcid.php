<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ORCID iD: 0000-0000-0000-000X with a valid ISO 7064 MOD 11-2 check digit.
 */
class Orcid implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/D', $value) !== 1) {
            $fail('Enter the ORCID iD as 0000-0000-0000-0000.');

            return;
        }

        $digits = str_replace('-', '', $value);
        $total = 0;
        for ($i = 0; $i < 15; $i++) {
            $total = ($total + (int) $digits[$i]) * 2;
        }
        $check = (12 - $total % 11) % 11;

        if ($digits[15] !== ($check === 10 ? 'X' : (string) $check)) {
            $fail('This ORCID iD is not valid. Please check it for typing mistakes.');
        }
    }
}
