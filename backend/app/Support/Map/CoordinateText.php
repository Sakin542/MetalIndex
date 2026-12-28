<?php

namespace App\Support\Map;

use App\Support\Sites\Coordinate;

/** Two coordinates typed into one box, e.g. "23.7104, 90.4074" or 23°42'37"N 90°24'27"E. */
final class CoordinateText
{
    /** Bangladesh and a little around it: here a place is expected. */
    private const EXPECTED = [87.5, 20.0, 93.0, 27.0];

    /**
     * @return array{latitude: float, longitude: float, warning: string|null, other: array{latitude: float, longitude: float}|null}|null
     *                                                                                                                                NULL: this is not a pair of coordinates
     */
    public static function read(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/\d/', $text) !== 1 || preg_match('/[^\d\s.,;+\-−–°º\'′’"″”NSEWnsew]/u', $text) === 1) {
            return null;
        }
        foreach (self::halves($text) as [$a, $b]) {
            $first = [Coordinate::parse($a, 'latitude'), Coordinate::parse($a, 'longitude')];
            $second = [Coordinate::parse($b, 'latitude'), Coordinate::parse($b, 'longitude')];
            // Letters say which is which, in any order.
            if (preg_match('/[EW]/i', $a) === 1 && $first[1] !== null && $second[0] !== null) {
                return self::result((float) $second[0], (float) $first[1], false);
            }
            if ($first[0] !== null && $second[1] !== null) {
                return self::result((float) $first[0], (float) $second[1], preg_match('/[NSEW]/i', $text) !== 1);
            }
        }

        return null;
    }

    /** Ways to cut the text in two. @return iterable<array{string, string}> */
    private static function halves(string $text): iterable
    {
        if (preg_match('/^([^,;]+)[,;]([^,;]+)$/', $text, $m) === 1) {
            yield [trim($m[1]), trim($m[2])];
        }
        if (preg_match('/^([^NSEW]+[NSEW])[\s,;]*([^NSEW]+[NSEW])$/iu', $text, $m) === 1 || preg_match('/^([NSEW][^NSEW]+?)[\s,;]*([NSEW][^NSEW]+)$/iu', $text, $m) === 1) {
            yield [trim($m[1], " \t,;"), trim($m[2])];
        }
        $parts = preg_split('/\s+/', $text);
        if (count($parts) % 2 === 0) {
            $middle = intdiv(count($parts), 2);
            yield [implode(' ', array_slice($parts, 0, $middle)), implode(' ', array_slice($parts, $middle))];
        }
    }

    private static function result(float $latitude, float $longitude, bool $mayBeSwapped): ?array
    {
        $possible = abs($latitude) <= 90 && abs($longitude) <= 180;
        $swapPossible = abs($longitude) <= 90 && abs($latitude) <= 180;
        if (! $possible) {
            return $mayBeSwapped && $swapPossible
                ? ['latitude' => $longitude, 'longitude' => $latitude, 'warning' => 'A latitude cannot be larger than 90, so the first number was read as the longitude.', 'other' => null]
                : null;
        }
        $swapped = $mayBeSwapped && $swapPossible && ! self::expected($latitude, $longitude) && self::expected($longitude, $latitude);

        return [
            'latitude' => $latitude, 'longitude' => $longitude,
            'warning' => $swapped ? 'Latitude and longitude may be the wrong way round: exchanged, the place is in Bangladesh.' : null,
            'other' => $swapped ? ['latitude' => $longitude, 'longitude' => $latitude] : null,
        ];
    }

    private static function expected(float $latitude, float $longitude): bool
    {
        [$w, $s, $e, $n] = self::EXPECTED;

        return $longitude >= $w && $longitude <= $e && $latitude >= $s && $latitude <= $n;
    }
}
