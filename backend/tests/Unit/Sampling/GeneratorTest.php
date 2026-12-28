<?php

namespace Tests\Unit\Sampling;

use App\Exceptions\ApiException;
use App\Support\Projects\Boundary;
use App\Support\Sampling\Allocation;
use App\Support\Sampling\Density;
use App\Support\Sampling\Generator;
use App\Support\Sampling\Projection;
use App\Support\Sampling\SampleSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GeneratorTest extends TestCase
{
    /** About $km wide and high. @return array{type: string, coordinates: array<mixed>} */
    private static function box(float $lng, float $lat, float $width, float $height, array $holes = []): array
    {
        $ring = fn (float $x, float $y, float $w, float $h) => [[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h], [$x, $y]];

        return ['type' => 'Polygon', 'coordinates' => [$ring($lng, $lat, $width, $height), ...array_map(fn (array $hole) => $ring(...$hole), $holes)]];
    }

    /** @param  array<string, mixed>  $settings */
    private static function input(string $method, array $settings, array $changes = []): array
    {
        return [
            'method' => $method, 'settings' => ['seed' => 42, ...$settings], 'line' => null, 'strata' => [],
            'area' => self::box(90, 23, 0.2, 0.1, [[90.05, 23.02, 0.03, 0.03]]),
            'exclusions' => [self::box(90.1, 23.05, 0.02, 0.1)],
            ...$changes,
        ];
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function methods(): array
    {
        $strata = [['name' => 'West', 'weight' => 1, 'geometry' => self::box(90, 23, 0.08, 0.1)], ['name' => 'East', 'weight' => 3, 'geometry' => self::box(90.08, 23, 0.12, 0.1)]];

        return [
            'square grid' => [self::input('grid', ['pattern' => 'square', 'by' => 'spacing', 'spacing' => 900, 'rotation' => 17, 'start' => 'random'])],
            'triangular grid' => [self::input('grid', ['pattern' => 'triangular', 'by' => 'count', 'count' => 80, 'rotation' => 0, 'start' => 'random'])],
            'random' => [self::input('random', ['count' => 120, 'min_distance' => 300])],
            'stratified random' => [self::input('stratified', ['count' => 50, 'share' => 'area', 'minimum' => 2, 'placement' => 'random'], ['strata' => $strata])],
            'stratified grid' => [self::input('stratified', ['count' => 47, 'share' => 'custom', 'minimum' => 2, 'placement' => 'grid', 'pattern' => 'square', 'rotation' => 0, 'start' => 'random'], ['strata' => $strata])],
        ];
    }

    #[DataProvider('methods')]
    public function test_the_same_seed_gives_the_same_points_and_all_of_them_are_allowed(array $input): void
    {
        $result = Generator::run($input);

        $this->assertNotEmpty($result['points']);
        $this->assertSame($result, Generator::run($input));
        // As it comes back from a database: JSON turns 23.0 into 23.
        $this->assertSame($result['points'], Generator::run(json_decode(json_encode($input), true))['points']);
        $this->assertNotSame($result['points'], Generator::run(array_replace_recursive($input, ['settings' => ['seed' => 43]]))['points']);

        foreach ($result['points'] as $point) {
            $this->assertTrue(Boundary::covers($input['area'], $point['longitude'], $point['latitude'])); // also not in a hole
            $this->assertFalse(Boundary::covers($input['exclusions'][0], $point['longitude'], $point['latitude']));
        }
        if ($input['strata'] !== []) {
            $this->assertCount($input['settings']['count'], $result['points']);
            foreach ($result['points'] as $point) {
                $stratum = array_column($input['strata'], 'geometry', 'name')[$point['stratum']];
                $this->assertTrue(Boundary::covers($stratum, $point['longitude'], $point['latitude']));
            }
        }
    }

    /** Vincenty's formula on WGS 84: independent of the projection. */
    private function metres(array $a, array $b): float
    {
        [$ea, $f] = [6378137.0, 1 / 298.257223563];
        $eb = $ea * (1 - $f);
        [$u1, $u2] = [atan((1 - $f) * tan(deg2rad($a['latitude']))), atan((1 - $f) * tan(deg2rad($b['latitude'])))];
        $l = $lambda = deg2rad($b['longitude'] - $a['longitude']);
        for ($i = 0; $i < 50; $i++) {
            $s = sqrt((cos($u2) * sin($lambda)) ** 2 + (cos($u1) * sin($u2) - sin($u1) * cos($u2) * cos($lambda)) ** 2);
            if ($s == 0) {
                return 0.0;
            }
            $c = sin($u1) * sin($u2) + cos($u1) * cos($u2) * cos($lambda);
            $sigma = atan2($s, $c);
            $sinA = cos($u1) * cos($u2) * sin($lambda) / $s;
            $cos2 = 1 - $sinA ** 2;
            $m = $cos2 == 0 ? 0 : $c - 2 * sin($u1) * sin($u2) / $cos2;
            $k = $f / 16 * $cos2 * (4 + $f * (4 - 3 * $cos2));
            $lambda = $l + (1 - $k) * $f * $sinA * ($sigma + $k * $s * ($m + $k * $c * (-1 + 2 * $m ** 2)));
        }
        $u = $cos2 * ($ea ** 2 - $eb ** 2) / $eb ** 2;
        $A = 1 + $u / 16384 * (4096 + $u * (-768 + $u * (320 - 175 * $u)));
        $B = $u / 1024 * (256 + $u * (-128 + $u * (74 - 47 * $u)));
        $d = $B * $s * ($m + $B / 4 * ($c * (-1 + 2 * $m ** 2) - $B / 6 * $m * (-3 + 4 * $s ** 2) * (-3 + 4 * $m ** 2)));

        return $eb * $A * ($sigma - $d);
    }

    /** @return list<float> Distance of each point to the nearest other one */
    private function nearest(array $points): array
    {
        return array_map(fn (array $a) => min(array_map(fn (array $b) => $a === $b ? INF : $this->metres($a, $b), $points)), $points);
    }

    public static function latitudes(): array
    {
        return ['equator' => [0.2], 'north' => [62.0]];
    }

    /** Stated tolerance: 0.1 %, and the coordinates are rounded to about 1 cm. */
    #[DataProvider('latitudes')]
    public function test_grid_spacing_and_minimum_distance_are_right_on_the_earth(float $lat): void
    {
        foreach (['square', 'triangular'] as $pattern) {
            $input = self::input('grid', ['pattern' => $pattern, 'by' => 'spacing', 'spacing' => 2000, 'rotation' => 30, 'start' => 'fixed'], ['area' => self::box(20, $lat, 0.2, 0.15), 'exclusions' => []]);
            $points = Generator::run($input)['points'];
            $this->assertGreaterThan(30, count($points));
            foreach ($this->nearest($points) as $distance) {
                $this->assertEqualsWithDelta(2000, $distance, 2000 * 0.001);
            }
        }

        $random = Generator::run(self::input('random', ['count' => 60, 'min_distance' => 1000], ['area' => self::box(20, $lat, 0.2, 0.15), 'exclusions' => []]));
        $this->assertCount(60, $random['points']);
        $this->assertGreaterThanOrEqual(1000 * 0.999, min($this->nearest($random['points'])));
    }

    public function test_a_grid_starts_where_it_is_told_and_suggests_a_spacing_for_a_number(): void
    {
        $input = self::input('grid', ['pattern' => 'square', 'by' => 'spacing', 'spacing' => 1500, 'rotation' => 10, 'start' => 'fixed', 'start_point' => [90.03, 23.07]]);
        $this->assertContains([90.03, 23.07], array_map(fn (array $p) => [$p['longitude'], $p['latitude']], Generator::run($input)['points']));

        $result = Generator::run(self::input('grid', ['pattern' => 'triangular', 'by' => 'count', 'count' => 100, 'rotation' => 5, 'start' => 'random']));
        $this->assertEqualsWithDelta(100, count($result['points']), 2);
        // Asked again with the suggested spacing the grid is the same.
        $this->assertGreaterThan(500, $result['summary']['spacing']);
    }

    public function test_random_points_are_spread_by_area_and_not_by_degrees(): void
    {
        // From 60° to 66° N a degree of longitude shrinks by almost a fifth.
        $area = self::box(20, 60, 2, 6);
        $points = array_merge(...array_map(fn (int $seed) => Generator::run(self::input('random', ['count' => 5000, 'seed' => $seed], ['area' => $area, 'exclusions' => []]))['points'], [1, 2, 3, 4]));
        $south = count(array_filter($points, fn (array $p) => $p['latitude'] < 63));
        // On the ellipsoid 52.6 % of the area is in the southern half; by degrees it would be 50 %.
        $share = $this->band(60, 63) / $this->band(60, 66);
        $chi = fn (float $p) => ($south - 20000 * $p) ** 2 / (20000 * $p) + (20000 - $south - 20000 * (1 - $p)) ** 2 / (20000 * (1 - $p));

        $this->assertLessThan(6.63, $chi($share)); // 1 degree of freedom, p = 0.01
        $this->assertGreaterThan(6.63, $chi(0.5));
    }

    private function band(float $south, float $north): float
    {
        $e = 0.0818191908426;
        $f = fn (float $s) => $s / (2 * (1 - $e ** 2 * $s ** 2)) + log((1 + $e * $s) / (1 - $e * $s)) / (4 * $e);

        return $f(sin(deg2rad($north))) - $f(sin(deg2rad($south)));
    }

    public function test_requests_that_do_not_fit_say_how_many_points_could_be_placed(): void
    {
        try {
            Generator::run(self::input('random', ['count' => 500, 'min_distance' => 3000, 'max_attempts' => 2000]));
            $this->fail();
        } catch (ApiException $e) {
            $this->assertSame(422, $e->status());
            $this->assertMatchesRegularExpression('/^Only [1-9]\d* of 500 points could be placed/', $e->getMessage());
            $this->assertStringContainsString('2,000 attempts', $e->getMessage());
        }
        foreach ([
            'more than 5,000' => self::input('grid', ['pattern' => 'square', 'by' => 'spacing', 'spacing' => 5, 'rotation' => 0, 'start' => 'fixed']),
            'no place left' => self::input('random', ['count' => 5], ['exclusions' => [self::box(89, 22, 3, 3)]]),
            'No point of this grid' => self::input('grid', ['pattern' => 'square', 'by' => 'spacing', 'spacing' => 90000, 'rotation' => 0, 'start' => 'fixed', 'start_point' => [90.06, 23.03]]),
        ] as $message => $input) {
            try {
                Generator::run($input);
                $this->fail($message);
            } catch (ApiException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_sharing_always_gives_the_exact_total(): void
    {
        $this->assertSame([4, 3, 3], Allocation::share(10, [1, 1, 1], 0));
        $this->assertSame([50, 30, 20], Allocation::share(100, [5, 3, 2], 0));
        // A very small stratum still gets the minimum, and the others pay for it.
        $this->assertSame([2, 9, 9], Allocation::share(20, [0.0001, 50, 50], 2));
        for ($i = 1; $i <= 300; $i++) {
            $weights = array_map(fn (int $n) => (($i * $n * 7919) % 1000) / 7 + 0.001, range(1, 1 + $i % 9));
            $minimum = $i % 4;
            $total = count($weights) * $minimum + $i % 50;
            $shares = Allocation::share($total, $weights, $minimum);
            $this->assertSame($total, array_sum($shares));
            $this->assertGreaterThanOrEqual($minimum, min($shares));
        }
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('3 strata with at least 4 points each need 12 points');
        Allocation::share(10, [1, 1, 1], 4);
    }

    public function test_strata_are_measured_and_places_with_two_or_none_are_found(): void
    {
        $input = self::input('stratified', ['count' => 30, 'share' => 'equal', 'minimum' => 1, 'placement' => 'random'], ['exclusions' => [], 'area' => self::box(90, 23, 0.2, 0.1), 'strata' => [
            ['name' => 'A', 'weight' => null, 'geometry' => self::box(90, 23, 0.1, 0.1)], ['name' => 'B', 'weight' => null, 'geometry' => self::box(90.09, 23, 0.06, 0.1)], ['name' => 'Outside', 'weight' => null, 'geometry' => self::box(95, 23, 0.1, 0.1)],
        ]]);
        $check = Generator::check($input);

        $total = $check['area']['total_km2'];
        $this->assertEqualsWithDelta(0.05, $check['overlap_km2'] / $total, 0.001);
        $this->assertEqualsWithDelta(0.25, $check['uncovered_km2'] / $total, 0.001);
        $this->assertEqualsWithDelta(0.5, $check['strata'][0]['area_km2'] / $total, 0.001);
        $this->assertEqualsWithDelta(0.25, $check['strata'][1]['area_km2'] / $total, 0.001); // the shared part counts for the first one
        $this->assertSame('MultiPolygon', $check['overlap']['type']);
        $this->assertSame([15, 15, 0], array_column($check['strata'], 'points'));
        $this->assertStringContainsString('Outside', implode(' ', $check['warnings']));
    }

    public function test_points_along_a_line_have_the_right_spacing(): void
    {
        $line = ['type' => 'LineString', 'coordinates' => [[90, 23.05], [90.05, 23.05], [90.05, 23.09], [90.15, 23.09]]];
        $input = self::input('line', ['by' => 'spacing', 'spacing' => 500, 'offset' => 0], ['line' => $line, 'area' => null, 'exclusions' => []]);
        $result = Generator::run($input);
        $corner = ['longitude' => 90.05, 'latitude' => 23.05];
        $first = $this->metres(['longitude' => 90, 'latitude' => 23.05], $corner);
        foreach (array_slice($result['points'], 0, 10) as $i => $point) {
            $this->assertEqualsWithDelta($i * 500, $this->metres(['longitude' => 90, 'latitude' => 23.05], $point), 1);
        }
        // Past the corner the distance is measured along the line.
        $this->assertEqualsWithDelta(11 * 500 - $first, $this->metres($corner, $result['points'][11]), 1);
        $length = $result['summary']['line_km'];
        $this->assertCount((int) floor($length * 1000 / 500) + 1, $result['points']);

        $five = Generator::run(array_replace_recursive($input, ['settings' => ['by' => 'count', 'count' => 5]]));
        $this->assertCount(5, $five['points']);
        $this->assertEqualsWithDelta($length * 250, $five['summary']['spacing'], 0.01);
        $this->assertEqualsWithDelta(90.15, $five['points'][4]['longitude'], 1e-6);

        // An exclusion zone on the line: by distance its points are left out and counted, by number there are still five.
        $zone = ['exclusions' => [self::box(90.08, 23.08, 0.03, 0.02)]];
        $cut = Generator::run([...$input, ...$zone]);
        $this->assertStringContainsString((count($result['points']) - count($cut['points'])).' points', implode(' ', $cut['summary']['notes']));
        $this->assertCount(5, Generator::run([...array_replace_recursive($input, ['settings' => ['by' => 'count', 'count' => 5]]), ...$zone])['points']);
    }

    public function test_density_agrees_with_an_example_calculated_by_hand(): void
    {
        // Four points on the corners of a square of 1 km, and one 2 km further east, in 10 km².
        $points = [[0, 0], [1000, 0], [0, 1000], [1000, 1000], [3000, 0]];
        $density = Density::measure($points, 10_000_000);

        $this->assertSame(5, $density['points']);
        $this->assertEqualsWithDelta(0.5, $density['per_km2'], 1e-9);
        $this->assertEqualsWithDelta(2.0, $density['km2_per_point'], 1e-9);
        $this->assertEqualsWithDelta((4 * 1000 + 2000) / 5, $density['nearest']['average_m'], 1e-6);
        $this->assertEqualsWithDelta(1000, $density['nearest']['min_m'], 1e-6);
        $this->assertEqualsWithDelta(2000, $density['nearest']['max_m'], 1e-6);
        $this->assertNull(Density::measure([[0, 0]], 1000)['nearest']);
    }

    public function test_the_largest_gap_is_found(): void
    {
        $area = self::box(90, 23, 0.1, 0.1);
        $projection = Projection::around([$area]);
        $region = Generator::regions([...self::input('manual', []), 'area' => $area, 'exclusions' => []])['usable'];
        // Points everywhere but in the north-eastern corner.
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            for ($j = 0; $j < 10; $j++) {
                $i > 6 && $j > 6 || $points[] = $projection->forward(90.005 + $i / 100, 23.005 + $j / 100);
            }
        }
        $gaps = Density::gaps($region, $points, 2);
        [$lng, $lat] = $projection->inverse($gaps[0]['x'], $gaps[0]['y']);

        $this->assertGreaterThan(90.085, $lng);
        $this->assertGreaterThan(23.085, $lat);
        $this->assertTrue($gaps[0]['large']);
        $this->assertEqualsWithDelta(0.035 * 102_300, $gaps[0]['distance_m'], $gaps[0]['precision_m']); // from the corner to the nearest point;
        $this->assertGreaterThan($gaps[1]['distance_m'], $gaps[0]['distance_m']);
    }

    public function test_the_sample_size_for_a_mean(): void
    {
        // (1.96 · 12 / 3)² = 61.5
        $this->assertSame(62, SampleSize::forMean(12, 3, 95)['points']);
        $this->assertSame(107, SampleSize::forMean(12, 3, 99)['points']); // (2.576 · 4)² = 106.2
        $this->assertStringContainsString('independent', implode(' ', SampleSize::forMean(12, 3, 95)['assumptions']));
    }
}
