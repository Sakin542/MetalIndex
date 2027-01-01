<?php

namespace App\Support\Custody;

/** Amounts of a container as text with six decimals, as the database has them. A volume is never turned into a mass. */
final class Amount
{
    /** unit => [what it measures, how many of the smallest unit] */
    private const UNITS = ['uL' => ['volume', '0.001'], 'mL' => ['volume', '1'], 'L' => ['volume', '1000'], 'mg' => ['mass', '0.001'], 'g' => ['mass', '1'], 'kg' => ['mass', '1000']];

    public const NAMES = ['uL', 'mL', 'L', 'mg', 'g', 'kg'];

    /** NULL: these units do not measure the same. */
    public static function convert(string $value, string $from, string $to): ?string
    {
        [$a, $b] = [self::UNITS[$from] ?? null, self::UNITS[$to] ?? null];

        return $a === null || $b === null || $a[0] !== $b[0] ? null : self::exact((float) $value * (float) $a[1] / (float) $b[1]);
    }

    public static function minus(string $all, string $part): string
    {
        return self::exact(max(0, (float) $all - (float) $part));
    }

    public static function isAtMost(string $part, string $all): bool
    {
        return round((float) $part, 6) <= round((float) $all, 6);
    }

    public static function words(string $value, ?string $unit): string
    {
        return rtrim(rtrim(self::exact((float) $value), '0'), '.').($unit === null ? '' : " {$unit}");
    }

    private static function exact(float $value): string
    {
        return number_format($value, 6, '.', '');
    }
}
