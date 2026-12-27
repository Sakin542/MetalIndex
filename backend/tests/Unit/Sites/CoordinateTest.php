<?php

namespace Tests\Unit\Sites;

use App\Support\Sites\Coordinate;
use App\Support\Sites\SiteRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CoordinateTest extends TestCase
{
    public static function readable(): array
    {
        return [
            'decimal' => ['23.7104167', 'latitude', '23.7104167'],
            'negative' => ['-23.7104167', 'latitude', '-23.7104167'],
            'a number' => [90.4074444, 'longitude', '90.4074444'],
            'eighth decimal is rounded' => ['23.71041666', 'latitude', '23.7104167'],
            'north' => ['23°42\'37.5"N', 'latitude', '23.7104167'],
            'south' => ['23°42\'37.5"S', 'latitude', '-23.7104167'],
            'east' => ['90°24\'26.8"E', 'longitude', '90.4074444'],
            'west' => ['90°24\'26.8"W', 'longitude', '-90.4074444'],
            'letter in front' => ['N 23°42\'37.5"', 'latitude', '23.7104167'],
            'spaces only' => ['23 42 37.5 n', 'latitude', '23.7104167'],
            'typographic marks' => ['23° 42′ 37.5″ S', 'latitude', '-23.7104167'],
            'minutes with decimals' => ['90°24.446667\'E', 'longitude', '90.4074445'],
            'decimal with a letter' => ['23.5 S', 'latitude', '-23.5000000'],
            'zero' => ['-0', 'latitude', '0.0000000'],
            'too large is read, and refused by the rules' => ['91', 'latitude', '91.0000000'],
        ];
    }

    #[DataProvider('readable')]
    public function test_it_reads_decimal_degrees_and_degrees_minutes_seconds(mixed $text, string $axis, string $expected): void
    {
        $this->assertSame($expected, Coordinate::parse($text, $axis));
    }

    public static function unreadable(): array
    {
        return [
            'words' => ['near the bridge', 'latitude'], 'letter of the other axis' => ['23°42\'37.5"E', 'latitude'], 'the other way round' => ['90 24 26 N', 'longitude'],
            'sign and letter' => ['-23.5 S', 'latitude'], 'two letters' => ['N 23.5 N', 'latitude'], 'minutes over 59' => ['23°60\'00"N', 'latitude'], 'seconds over 59' => ['23°42\'60"N', 'latitude'],
            'both in one field' => ['23.7, 90.4', 'latitude'], 'decimal comma' => ['23,71', 'latitude'], 'exponent' => ['1e1', 'latitude'], 'empty' => ['', 'latitude'], 'list' => [['23'], 'latitude'],
        ];
    }

    #[DataProvider('unreadable')]
    public function test_what_is_not_a_coordinate_is_not_guessed(mixed $text, string $axis): void
    {
        $this->assertNull(Coordinate::parse($text, $axis));
    }

    public function test_distances(): void
    {
        $this->assertEqualsWithDelta(111195, Coordinate::metres(0, 0, 1, 0), 1);
        $this->assertEqualsWithDelta(10, Coordinate::metres('23.7000000', '90.4000000', '23.7000899', '90.4000000'), 0.05);
        // A degree of longitude is shorter in the north.
        $this->assertEqualsWithDelta(55597, Coordinate::metres(60, 10, 60, 11), 10);
        $this->assertEqualsWithDelta(0, Coordinate::metres(1, 180, 1, -180), 0.001);
    }

    public function test_depths(): void
    {
        $depth = fn ($min, $max, $unit = 'cm', $from = 'ground') => ['min_depth' => $min, 'max_depth' => $max, 'unit' => $unit, 'measured_from' => $from];

        $this->assertSame(['0.1500', '1.5000'], [SiteRules::metres(15, 'cm'), SiteRules::metres('1.5', 'm')]);
        // They touch, are deeper, or start at another surface.
        $this->assertSame([], SiteRules::depthErrors([$depth(0, 15), $depth(15, 30), $depth(0.3, 1, 'm'), $depth(0, 15, 'cm', 'bed')]));
        // The same depths in another unit.
        $this->assertSame(['depths.1.min_depth'], array_keys(SiteRules::depthErrors([$depth(0, 20), $depth(0.1, 0.3, 'm')])));
        $this->assertSame(['depths.1.min_depth'], array_keys(SiteRules::depthErrors([$depth(5, 5), $depth(5, 5)])));
        $this->assertSame(['depths.0.min_depth'], array_keys(SiteRules::depthErrors([$depth(30, 15)])));
    }
}
