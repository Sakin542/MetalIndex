<?php

namespace Tests\Unit\Sampling;

use App\Exceptions\ApiException;
use App\Support\Sampling\Projection;
use App\Support\Sampling\Region;
use App\Support\Sampling\SeededRandom;
use App\Support\Sites\Coordinate;
use PHPUnit\Framework\TestCase;

class GeometryTest extends TestCase
{
    /** @return list<list<array{float, float}>> A polygon with one ring */
    private function box(float $x1, float $y1, float $x2, float $y2): array
    {
        return [[[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2], [$x1, $y1]]];
    }

    public function test_the_projection_gives_the_published_example(): void
    {
        // IOGP Guidance Note 7-2, Lambert Azimuthal Equal Area: 50°N 5°E in ETRS89 / LAEA Europe.
        [$x, $y] = (new Projection(10, 52))->forward(5, 50);

        $this->assertEqualsWithDelta(3962799.45, $x + 4321000, 0.01);
        $this->assertEqualsWithDelta(2999718.85, $y + 3210000, 0.01);
    }

    public function test_the_way_back_gives_the_same_place_everywhere(): void
    {
        foreach ([[0, 0], [90.4, 23.7], [25, 65], [-70, -40], [179, 10]] as [$lng, $lat]) {
            $projection = new Projection($lng, $lat);
            foreach ([[0, 0], [250000, -100000], [-300000, 300000], [12.34, 56.78]] as [$x, $y]) {
                [$backLng, $backLat] = $projection->inverse($x, $y);
                [$againX, $againY] = $projection->forward($backLng, $backLat);
                $this->assertEqualsWithDelta($x, $againX, 0.005);
                $this->assertEqualsWithDelta($y, $againY, 0.005);
            }
        }
    }

    public function test_areas_that_are_too_large_are_refused_and_large_ones_get_a_warning(): void
    {
        $ring = fn (float $half) => [['type' => 'Polygon', 'coordinates' => [[[90 - $half, 23 - $half], [90 + $half, 23 - $half], [90 + $half, 23 + $half], [90 - $half, 23 + $half], [90 - $half, 23 - $half]]]]];

        $this->assertNull(Projection::around($ring(0.5))->warning());
        $this->assertStringContainsString('250 km', Projection::around($ring(2.5))->warning());
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('500 km');
        Projection::around($ring(5));
    }

    public function test_the_area_of_a_region_with_a_hole_an_exclusion_and_two_parts(): void
    {
        $area = [[$this->box(0, 0, 100, 100)[0], $this->box(10, 10, 30, 30)[0]], $this->box(200, 0, 210, 10)];
        // Half of the first exclusion lies outside; the second covers part of the first again.
        $exclusions = [$this->box(90, 0, 110, 100), $this->box(80, 0, 95, 50)];

        $regions = Region::overlay([$area, $exclusions], fn (array $in) => $in[0] ? ['total', $in[1] ? 'excluded' : 'usable'] : []);

        $this->assertEqualsWithDelta(10000 - 400 + 100, $regions['total']->area(), 1e-6);
        $this->assertEqualsWithDelta(1000 + 500, $regions['excluded']->area(), 1e-6);
        $this->assertEqualsWithDelta(8200, $regions['usable']->area(), 1e-6);
        $this->assertTrue($regions['usable']->contains(50, 50));
        foreach ([[20, 20], [85, 20], [95, 80], [150, 5]] as [$x, $y]) {
            $this->assertFalse($regions['usable']->contains($x, $y));
        }
    }

    public function test_crossing_triangles_overlap_in_the_right_area(): void
    {
        // Two triangles that make a star; the shared part is a hexagon.
        $h = sqrt(3) * 3;
        $up = [[[0, 0], [6, 0], [3, $h], [0, 0]]];
        $down = [[[0, $h * 2 / 3], [6, $h * 2 / 3], [3, -$h / 3], [0, $h * 2 / 3]]];

        $regions = Region::overlay([[$up], [$down]], fn (array $in) => $in[0] && $in[1] ? ['both'] : []);

        $this->assertEqualsWithDelta(6 * sqrt(3), $regions['both']->area(), 1e-6);
    }

    public function test_an_area_on_the_earth_is_measured_correctly_near_the_equator_and_far_north(): void
    {
        foreach ([0.5, 23.7, 65.0, -45.0] as $lat) {
            $box = ['type' => 'Polygon', 'coordinates' => $this->box(90, $lat, 90.1, $lat + 0.1)];
            $projection = Projection::around([$box]);
            $area = Region::overlay([$projection->polygons($box)], fn (array $in) => $in[0] ? ['a'] : [])['a']->area();

            $this->assertEqualsWithDelta($this->cell($lat, $lat + 0.1, 0.1), $area, $area * 1e-5, "at {$lat}");
        }
    }

    /** Exact area between two latitudes on WGS 84, by the formula for the ellipsoid. */
    private function cell(float $south, float $north, float $width): float
    {
        $b = 6356752.314245;
        $e = 0.0818191908426;
        $f = function (float $lat) use ($e): float {
            $s = sin(deg2rad($lat));

            return $s / (2 * (1 - $e ** 2 * $s ** 2)) + log((1 + $e * $s) / (1 - $e * $s)) / (4 * $e);
        };

        return $b ** 2 * deg2rad($width) * ($f($north) - $f($south));
    }

    public function test_random_places_are_spread_by_area(): void
    {
        // A triangle, a small square and a hole: 16 bands of the same area in each direction must get the same share.
        $shape = [[[[0, 0], [400, 0], [0, 400], [0, 0]], $this->box(50, 50, 100, 100)[0]], $this->box(500, 0, 600, 100)];
        $region = Region::overlay([$shape], fn (array $in) => $in[0] ? ['a'] : [])['a'];
        $random = new SeededRandom(7);
        $counts = ['triangle' => 0, 'square' => 0, 'corner' => 0];
        for ($i = 0; $i < 20000; $i++) {
            [$x, $y] = $region->pick($random);
            $this->assertTrue($region->contains($x, $y));
            $counts[$x > 450 ? 'square' : ($x + $y < 100 ? 'corner' : 'triangle')]++;
        }
        $total = 80000 - 2500 + 10000;
        $expected = ['square' => 10000 / $total, 'corner' => 5000 / $total, 'triangle' => (80000 - 2500 - 5000) / $total];
        $chi = 0;
        foreach ($expected as $key => $share) {
            $chi += ($counts[$key] - 20000 * $share) ** 2 / (20000 * $share);
        }
        $this->assertLessThan(13.8, $chi); // 2 degrees of freedom, p = 0.001
    }

    public function test_the_seed_decides_the_numbers(): void
    {
        $numbers = function (int $seed) {
            $random = new SeededRandom($seed);

            return [$random->next(), $random->next(), $random->next()];
        };
        $this->assertSame($numbers(42), $numbers(42));
        $this->assertNotSame($numbers(42), $numbers(43));
        foreach ($numbers(1) as $number) {
            $this->assertTrue($number >= 0 && $number < 1);
        }
        // Fixed for ever: another value would mean that saved plans can no longer be repeated.
        $this->assertEqualsWithDelta(0.08386297105988216, $numbers(42)[0], 1e-15);
    }

    public function test_distances_in_the_plane_agree_with_distances_on_the_earth(): void
    {
        foreach ([1.0, 60.0] as $lat) {
            $projection = new Projection(30, $lat);
            // 200 km from the centre, 5 km apart.
            [[$lng1, $lat1], [$lng2, $lat2]] = [$projection->inverse(200000, 0), $projection->inverse(200000, 5000)];
            $this->assertEqualsWithDelta(5000, Coordinate::metres($lat1, $lng1, $lat2, $lng2), 5000 * 0.006); // the sphere itself is off by up to 0.56 %
        }
    }
}
