<?php

namespace App\Support\Projects;

use Illuminate\Validation\ValidationException;

/**
 * The outline of a study area as GeoJSON, drawn or uploaded: checked, cleaned and measured.
 * Accepts a Polygon or MultiPolygon, or a Feature or FeatureCollection with exactly one.
 *
 * shortcut: an area across the 180° meridian is measured wrongly, split it there when the first project needs it.
 */
final class Boundary
{
    public const MAX_POINTS = 2000;

    public const MAX_BYTES = 1_000_000;

    private const EARTH_KM = 6371.0088;

    /**
     * @param  list<list<list<array{float, float}>>>  $polygons  Polygon > ring > [longitude, latitude]
     */
    private function __construct(private readonly array $polygons) {}

    /** @param  array<mixed>  $geojson  @throws ValidationException */
    public static function from(array $geojson): self
    {
        strlen((string) json_encode($geojson)) <= self::MAX_BYTES || self::fail('The boundary is too large. The limit is 1 MB.');
        $geometry = self::geometry($geojson);
        $coordinates = $geometry['coordinates'] ?? null;
        is_array($coordinates) && $coordinates !== [] || self::fail('The boundary has no coordinates.');

        $points = 0;
        $polygons = [];
        foreach ($geometry['type'] === 'Polygon' ? [$coordinates] : array_values($coordinates) as $polygon) {
            is_array($polygon) && $polygon !== [] || self::fail('One part of the boundary has no coordinates.');
            $rings = [];
            foreach ($polygon as $ring) {
                is_array($ring) || self::fail('The boundary is not a valid polygon.');
                $points += count($ring);
                $points <= self::MAX_POINTS || self::fail('The boundary has too many points. The limit is '.self::MAX_POINTS.'. Simplify it first.');
                $rings[] = self::ring(array_values($ring));
            }
            $polygons[] = $rings;
        }
        self::checkCrossings($polygons);

        return new self($polygons);
    }

    /** @return array{type: string, coordinates: array<mixed>} */
    public function toArray(): array
    {
        return count($this->polygons) === 1
            ? ['type' => 'Polygon', 'coordinates' => $this->polygons[0]]
            : ['type' => 'MultiPolygon', 'coordinates' => $this->polygons];
    }

    public function areaKm2(): float
    {
        $area = 0.0;
        foreach ($this->polygons as $rings) {
            foreach ($rings as $i => $ring) {
                $area += ($i === 0 ? 1 : -1) * self::ringArea($ring); // the other rings are holes
            }
        }

        return round($area, 4);
    }

    /** Whether a place lies in a saved boundary (toArray()), and not in one of its holes. @param  array{type: string, coordinates: array<mixed>}  $boundary */
    public static function covers(array $boundary, float $longitude, float $latitude): bool
    {
        foreach ($boundary['type'] === 'Polygon' ? [$boundary['coordinates']] : $boundary['coordinates'] as $rings) {
            $inHole = array_filter(array_slice($rings, 1), fn (array $hole) => self::contains($hole, [$longitude, $latitude])) !== [];
            if (! $inHole && self::contains($rings[0], [$longitude, $latitude])) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<mixed>  $geojson  @return array<string, mixed> */
    private static function geometry(array $geojson): array
    {
        $type = $geojson['type'] ?? null;

        if ($type === 'FeatureCollection') {
            $features = $geojson['features'] ?? null;
            is_array($features) && count($features) === 1 && is_array($features[0] ?? null) || self::fail('The file must contain exactly one area.');

            return self::geometry($features[0]);
        }
        if ($type === 'Feature') {
            is_array($geojson['geometry'] ?? null) || self::fail('The area in this file has no outline.');

            return self::geometry($geojson['geometry']);
        }
        in_array($type, ['Polygon', 'MultiPolygon'], true) || self::fail('Use a GeoJSON polygon. Points and lines are not areas.');

        return $geojson;
    }

    /** @param  list<mixed>  $ring  @return list<array{float, float}> */
    private static function ring(array $ring): array
    {
        $clean = [];
        foreach ($ring as $point) {
            $ok = is_array($point) && array_is_list($point) && count($point) >= 2
                && (is_int($point[0]) || is_float($point[0])) && (is_int($point[1]) || is_float($point[1]));
            $ok || self::fail('Every point needs a longitude and a latitude, as numbers.');
            abs($point[0]) <= 180 && abs($point[1]) <= 90 || self::fail('A point is outside the Earth: longitude goes from -180 to 180, latitude from -90 to 90. GeoJSON writes the longitude first.');
            $clean[] = [round((float) $point[0], 7), round((float) $point[1], 7)];
        }
        count($clean) >= 4 || self::fail('An area needs at least three corners.');
        $clean[0] === $clean[count($clean) - 1] || self::fail('The outline is not closed: the last point must be the same as the first.');
        // The same point twice in a row says nothing and would look like a crossing.
        $clean = array_values(array_filter($clean, fn (array $p, int $i) => $i === 0 || $p !== $clean[$i - 1], ARRAY_FILTER_USE_BOTH));
        count($clean) >= 4 && self::ringArea($clean) > 1e-9 || self::fail('The outline has no area, or crosses itself.');

        return $clean;
    }

    /** On a sphere. @param  list<array{float, float}>  $ring */
    private static function ringArea(array $ring): float
    {
        $sum = 0.0;
        for ($i = 1; $i < count($ring); $i++) {
            $sum += deg2rad($ring[$i][0] - $ring[$i - 1][0]) * (2 + sin(deg2rad($ring[$i - 1][1])) + sin(deg2rad($ring[$i][1])));
        }

        return abs($sum * self::EARTH_KM ** 2 / 2);
    }

    /** No line crosses another one, holes are inside their area, and parts do not lie in each other. */
    private static function checkCrossings(array $polygons): void
    {
        $lines = [];
        foreach ($polygons as $p => $rings) {
            foreach ($rings as $r => $ring) {
                for ($i = 1; $i < count($ring); $i++) {
                    [$a, $b] = [$ring[$i - 1], $ring[$i]];
                    $lines[] = [min($a[0], $b[0]), max($a[0], $b[0]), $a, $b, "{$p}-{$r}", $i, count($ring) - 1];
                }
            }
        }
        // Sorted by their western end, a line only meets the ones that start before it ends.
        usort($lines, fn (array $x, array $y) => $x[0] <=> $y[0]);
        foreach ($lines as $i => [, $end, $a, $b, $ring, $number, $size]) {
            for ($j = $i + 1; $j < count($lines) && $lines[$j][0] <= $end; $j++) {
                [, , $c, $d, $otherRing, $otherNumber] = $lines[$j];
                $gap = abs($number - $otherNumber);
                $neighbours = $ring === $otherRing && ($gap === 1 || $gap === $size - 1);
                self::cross($a, $b, $c, $d, $neighbours) && self::fail('The outline crosses itself. Draw it again, or repair the file.');
            }
        }

        foreach ($polygons as $p => $rings) {
            foreach (array_slice($rings, 1) as $hole) {
                self::contains($rings[0], $hole[0]) || self::fail('A hole lies outside its area.');
            }
            foreach ($polygons as $q => $other) {
                $p !== $q && self::contains($other[0], $rings[0][0]) && ! array_filter(array_slice($other, 1), fn (array $hole) => self::contains($hole, $rings[0][0]))
                    && self::fail('Two parts of the boundary cover the same place.');
            }
        }
    }

    /** Whether two lines cross or touch. Neighbours share a corner; they only may not run back over each other. */
    private static function cross(array $a, array $b, array $c, array $d, bool $neighbours): bool
    {
        $side = fn (array $p, array $q, array $r) => (($q[0] - $p[0]) * ($r[1] - $p[1]) - ($q[1] - $p[1]) * ($r[0] - $p[0])) <=> 0.0;
        $between = fn (array $p, array $q, array $r) => min($p[0], $q[0]) <= $r[0] && $r[0] <= max($p[0], $q[0]) && min($p[1], $q[1]) <= $r[1] && $r[1] <= max($p[1], $q[1]);

        if ($neighbours) {
            [$shared, $far, $other] = match (true) {
                $b === $c => [$b, $a, $d], $a === $d => [$a, $b, $c], $a === $c => [$a, $b, $d], default => [$b, $a, $c],
            };

            return $side($shared, $far, $other) === 0 && ($between($shared, $far, $other) || $between($shared, $other, $far));
        }

        [$s1, $s2, $s3, $s4] = [$side($a, $b, $c), $side($a, $b, $d), $side($c, $d, $a), $side($c, $d, $b)];

        return ($s1 !== $s2 && $s3 !== $s4)
            || ($s1 === 0 && $between($a, $b, $c)) || ($s2 === 0 && $between($a, $b, $d)) || ($s3 === 0 && $between($c, $d, $a)) || ($s4 === 0 && $between($c, $d, $b));
    }

    /** @param  list<array{float, float}>  $ring  @param  array{float, float}  $point */
    private static function contains(array $ring, array $point): bool
    {
        $inside = false;
        for ($i = 1; $i < count($ring); $i++) {
            [[$x1, $y1], [$x2, $y2]] = [$ring[$i - 1], $ring[$i]];
            if (($y1 > $point[1]) !== ($y2 > $point[1]) && $point[0] < ($x2 - $x1) * ($point[1] - $y1) / ($y2 - $y1) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['boundary' => [$message]]);
    }
}
