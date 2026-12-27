<?php

namespace App\Support\Sites;

/**
 * Latitudes and longitudes (WGS 84). They are kept as text with 7 decimals (about 1 cm),
 * never as a float.
 */
final class Coordinate
{
    private const EARTH_M = 6371008.8;

    /**
     * Decimal degrees ("-23.7", "23.7 S") or degrees, minutes and seconds (23°42'37.5"N,
     * "23 42 37.5 N", 23°42.625'N).
     *
     * @param  'latitude'|'longitude'  $axis
     * @return string|null  Decimal degrees with 7 decimals; null when it cannot be read or the letter does not fit
     */
    public static function parse(mixed $text, string $axis): ?string
    {
        if (is_int($text) || is_float($text)) {
            return self::format((float) $text);
        }
        if (! is_string($text)) {
            return null;
        }
        $text = strtoupper(trim(str_replace(['−', '–'], '-', $text)));
        $letters = $axis === 'latitude' ? 'NS' : 'EW';
        // The letter may stand in front or behind, but only once.
        if (preg_match("/^([{$letters}])?\\s*([^A-Z]+?)\\s*([{$letters}])?$/u", $text, $m) !== 1 || (($m[1] ?? '') !== '' && ($m[3] ?? '') !== '')) {
            return null;
        }
        $letter = ($m[1] ?? '') ?: ($m[3] ?? '');
        if (preg_match('/^([+-]?)(\d{1,3}(?:\.\d+)?)(?:\s*[°º]\s*|\s+|$)(?:(\d{1,2}(?:\.\d+)?)(?:\s*[\'′’]\s*|\s+|$))?(?:(\d{1,2}(?:\.\d+)?)\s*(?:"|″|”|\'\')?)?$/u', $m[2], $part) !== 1) {
            return null;
        }
        [$sign, $degrees, $minutes, $seconds] = [$part[1], $part[2], $part[3] ?? '', $part[4] ?? ''];
        $wrong = ($sign === '-' && $letter !== '')
            || ($minutes !== '' && (str_contains($degrees, '.') || (float) $minutes >= 60))
            || ($seconds !== '' && ($minutes === '' || str_contains($minutes, '.') || (float) $seconds >= 60));
        if ($wrong) {
            return null;
        }
        $value = (float) $degrees + (float) $minutes / 60 + (float) $seconds / 3600;

        return self::format($sign === '-' || in_array($letter, ['S', 'W'], true) ? -$value : $value);
    }

    public static function format(float $value): string
    {
        $text = number_format($value, 7, '.', '');

        return $text === '-0.0000000' ? '0.0000000' : $text;
    }

    /** Metres between two places, on a sphere. */
    public static function metres(float|string $lat1, float|string $lng1, float|string $lat2, float|string $lng2): float
    {
        [$a1, $a2] = [deg2rad((float) $lat1), deg2rad((float) $lat2)];
        $h = sin(($a2 - $a1) / 2) ** 2 + cos($a1) * cos($a2) * sin(deg2rad((float) $lng2 - (float) $lng1) / 2) ** 2;

        return 2 * self::EARTH_M * asin(min(1, sqrt($h)));
    }
}
