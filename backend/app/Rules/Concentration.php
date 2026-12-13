<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A heavy-metal concentration value.
 *
 * - numeric, written in plain decimal notation (no "1e-3")
 * - not negative (zero allowed for measurements, e.g. below detection;
 *   pass $allowZero = false for limits and reference values)
 * - no larger than the configured maximum
 * - at most the configured number of decimal places, so nothing is silently
 *   rounded away when stored in a DECIMAL(16,6) column
 */
class Concentration implements ValidationRule
{
    public function __construct(private readonly bool $allowZero = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_bool($value) || ! is_numeric($value)) {
            $fail('The :attribute must be a numeric concentration.');

            return;
        }

        $text = (string) $value;

        if (stripos($text, 'e') !== false) {
            $fail('The :attribute must be written in decimal notation (e.g. 0.0005).');

            return;
        }

        $number = (float) $value;
        ['max' => $max, 'decimals' => $decimals] = config('metalindex.validation.concentration');

        if ($number < 0 || (! $this->allowZero && $number == 0.0)) {
            $fail($this->allowZero
                ? 'The :attribute must not be negative.'
                : 'The :attribute must be greater than 0.');

            return;
        }

        if ($number > $max) {
            $fail("The :attribute may not be greater than {$max}.");

            return;
        }

        if (preg_match('/\.(\d+)$/', $text, $matches) && strlen(rtrim($matches[1], '0')) > $decimals) {
            $fail("The :attribute may have at most {$decimals} decimal places.");
        }
    }
}
