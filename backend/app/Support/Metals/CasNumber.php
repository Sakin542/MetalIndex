<?php

namespace App\Support\Metals;

/** CAS Registry Numbers: 2 to 7 digits, 2 digits and a check digit. */
final class CasNumber
{
    public static function isValid(string $number): bool
    {
        if (preg_match('/^([1-9]\d{1,6})-(\d{2})-(\d)$/D', $number, $part) !== 1) {
            return false;
        }
        // From the right, every digit before the check digit counts once, twice, three times and so on.
        $sum = 0;
        foreach (str_split(strrev($part[1].$part[2])) as $place => $digit) {
            $sum += ($place + 1) * (int) $digit;
        }

        return $sum % 10 === (int) $part[3];
    }
}
