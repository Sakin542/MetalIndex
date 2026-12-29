<?php

namespace App\Support\Tracking;

/**
 * The code on a label: ten random characters and a check character. 0, O, 1, I and L are
 * left out because people mix them up. That leaves 31, a prime number, so the weighted sum
 * finds every single wrong character and every two neighbours that changed places.
 *
 * The browser has the same rule in src/lib/tracking.js.
 */
final class CodeFormat
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const LENGTH = 11;

    public static function make(): string
    {
        $code = '';
        for ($i = 1; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, 30)];
        }

        return $code.self::check($code);
    }

    /** The code in what was typed: spaces, hyphens and small letters do not matter. NULL when it cannot be one. */
    public static function read(string $text): ?string
    {
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $text));

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/D', $code) === 1 && self::check($code) === $code[self::LENGTH - 1] ? $code : null;
    }

    private static function check(string $code): string
    {
        $sum = 0;
        for ($i = 0; $i < self::LENGTH - 1; $i++) {
            $sum += ($i + 1) * strpos(self::ALPHABET, $code[$i]);
        }

        return self::ALPHABET[$sum % 31];
    }
}
