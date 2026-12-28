<?php

namespace App\Support\Sampling;

/** How dense a plan is, and where its largest gaps are. Places are in metres in the plane of the Projection. */
final class Density
{
    /** Gaps are looked for on a grid with about this many places. */
    private const PROBES = 3000;

    /**
     * @param  list<array{float, float}>  $points
     * @param  float|null  $area  Square metres where points may be
     * @return array{points: int, per_km2: float|null, km2_per_point: float|null, nearest: array{average_m: float, min_m: float, max_m: float}|null}
     */
    public static function measure(array $points, ?float $area): array
    {
        $count = count($points);
        $index = PointIndex::of($points);
        $nearest = $count < 2 ? [] : array_map(fn (array $p) => $index->nearest($p[0], $p[1], self: true), $points);

        return [
            'points' => $count,
            'per_km2' => $area > 0 ? $count / ($area / 1e6) : null,
            'km2_per_point' => $area > 0 && $count > 0 ? $area / 1e6 / $count : null,
            'nearest' => $nearest === [] ? null : ['average_m' => array_sum($nearest) / $count, 'min_m' => min($nearest), 'max_m' => max($nearest)],
        ];
    }

    /**
     * The places farthest from any point, one after the other: each one found counts as a point
     * for the next. A gap is large when it is wider than the side of a square with the average
     * area per point. (In a square grid no place is farther away than 0.71 of it.)
     *
     * @param  list<array{float, float}>  $points
     * @return list<array{x: float, y: float, distance_m: float, precision_m: float, large: bool}>
     */
    public static function gaps(Region $region, array $points, int $count): array
    {
        if ($points === []) {
            return [];
        }
        $step = sqrt($region->area() / self::PROBES);
        // Not in the middle of a cell, so the probes do not stand in line with a grid of the plan.
        $probes = (new Grid('triangular', shift: [0.38, 0.24]))->points($region, $step);
        $index = PointIndex::of($points);
        $distances = array_map(fn (array $p) => $index->nearest($p[0], $p[1]), $probes);
        $side = sqrt($region->area() / count($points));

        $gaps = [];
        while (count($gaps) < $count && $distances !== [] && ($far = max($distances)) > $step) {
            [$x, $y] = $probes[array_search($far, $distances, true)];
            $gaps[] = ['x' => $x, 'y' => $y, 'distance_m' => $far, 'precision_m' => $step, 'large' => $far > $side];
            foreach ($probes as $i => [$px, $py]) {
                $distances[$i] = min($distances[$i], hypot($px - $x, $py - $y));
            }
        }

        return $gaps;
    }
}
