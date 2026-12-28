<?php

namespace App\Support\Map;

/**
 * GeoJSON geometries as arrays, [longitude, latitude] in WGS 84. Checking, measuring their
 * box, simplifying for display and writing them for MySQL. MySQL 8.4 cannot simplify
 * geographic shapes (error 3618), so that is done here.
 */
final class Geometry
{
    private const TYPES = ['Point' => 1, 'LineString' => 2, 'Polygon' => 3, 'MultiPoint' => 4, 'MultiLineString' => 5, 'MultiPolygon' => 6];

    /** How deep the points are below "coordinates". */
    private const DEPTH = ['Point' => 0, 'LineString' => 1, 'Polygon' => 2, 'MultiPoint' => 1, 'MultiLineString' => 2, 'MultiPolygon' => 3];

    /**
     * Checked. Heights and repeated points are dropped; nothing is rounded, because that can make an outline cross itself.
     *
     * @param  mixed  $geometry
     * @return array{type: string, coordinates: array<mixed>}
     *
     * @throws BadShape
     */
    public static function clean(mixed $geometry): array
    {
        $type = is_array($geometry) ? ($geometry['type'] ?? null) : null;
        is_string($type) && isset(self::TYPES[$type]) || throw new BadShape($geometry === null ? 'without a shape' : 'of a type that is not supported');
        is_array($geometry['coordinates'] ?? null) && $geometry['coordinates'] !== [] || throw new BadShape('without coordinates');
        $c = $geometry['coordinates'];

        return ['type' => $type, 'coordinates' => match ($type) {
            'Point' => self::point($c),
            'MultiPoint' => array_map(self::point(...), array_values($c)),
            'LineString' => self::line($c),
            'MultiLineString' => array_map(self::line(...), array_values($c)),
            'Polygon' => self::polygon($c),
            'MultiPolygon' => array_map(self::polygon(...), array_values($c)),
        }];
    }

    /** For ST_GeomFromWKB(?, 4326, 'axis-order=long-lat'). @param  array{type: string, coordinates: array<mixed>}  $geometry */
    public static function wkb(array $geometry): string
    {
        return self::pack(self::TYPES[$geometry['type']], $geometry['coordinates']);
    }

    /** @return array{float, float, float, float} West, south, east, north */
    public static function bounds(array $geometry): array
    {
        $box = [INF, INF, -INF, -INF];
        foreach (self::paths($geometry) as $path) {
            foreach ($path as [$x, $y]) {
                $box = [min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y)];
            }
        }

        return $box;
    }

    public static function countPoints(array $geometry): int
    {
        $total = 0;
        foreach (self::paths($geometry) as $path) {
            $total += count($path);
        }

        return $total;
    }

    /** point, line or polygon */
    public static function family(string $type): string
    {
        return match ($type) {
            'Point', 'MultiPoint' => 'point', 'LineString', 'MultiLineString' => 'line', default => 'polygon'
        };
    }

    /**
     * Fewer points, none of them moved (Douglas-Peucker). Rings smaller than the tolerance
     * disappear; NULL when nothing is left.
     *
     * @param  float  $tolerance  In degrees of latitude
     */
    public static function simplify(array $geometry, float $tolerance, int $decimals): ?array
    {
        $depth = self::DEPTH[$geometry['type']];
        if ($depth === 0 || $geometry['type'] === 'MultiPoint') {
            return $geometry;
        }
        $closed = in_array($geometry['type'], ['Polygon', 'MultiPolygon'], true);
        $walk = function (array $part, int $depth) use (&$walk, $closed, $tolerance, $decimals): ?array {
            if ($depth === 1) {
                return self::thin($part, $tolerance, $decimals, $closed);
            }
            $kept = [];
            foreach (array_values($part) as $i => $child) {
                $child = $walk($child, $depth - 1);
                if ($child !== null) {
                    $kept[] = $child;
                } elseif ($closed && $depth === 2 && $i === 0) {
                    return null; // without its outer ring there is no polygon
                }
            }

            return $kept === [] ? null : $kept;
        };
        $coordinates = $walk($geometry['coordinates'], $depth);

        return $coordinates === null ? null : ['type' => $geometry['type'], 'coordinates' => $coordinates];
    }

    /**
     * A point that is certainly inside an area: the middle of the widest part of the row
     * half way up its largest ring.
     *
     * @return array{float, float}
     */
    public static function inside(array $geometry): array
    {
        $polygons = $geometry['type'] === 'Polygon' ? [$geometry['coordinates']] : $geometry['coordinates'];
        [$best, $size] = [$polygons[0], -1.0];
        foreach ($polygons as $polygon) {
            [$w, $s, $e, $n] = self::bounds(['type' => 'LineString', 'coordinates' => $polygon[0]]);
            if (($e - $w) * ($n - $s) > $size) {
                [$best, $size, $middle] = [$polygon, ($e - $w) * ($n - $s), ($s + $n) / 2 + 1e-9];
            }
        }
        $cuts = [];
        foreach ($best as $ring) {
            for ($i = 1, $n = count($ring); $i < $n; $i++) {
                [[$ax, $ay], [$bx, $by]] = [$ring[$i - 1], $ring[$i]];
                if ($ay > $middle !== $by > $middle) {
                    $cuts[] = $ax + ($middle - $ay) / ($by - $ay) * ($bx - $ax);
                }
            }
        }
        sort($cuts);
        [$x, $wide] = [$best[0][0][0], -1.0];
        for ($i = 1; $i < count($cuts); $i += 2) {
            if ($cuts[$i] - $cuts[$i - 1] > $wide) {
                [$x, $wide] = [($cuts[$i] + $cuts[$i - 1]) / 2, $cuts[$i] - $cuts[$i - 1]];
            }
        }

        return [$x, $middle];
    }

    /** Every line, ring or single point. @return iterable<list<array{float, float}>> */
    private static function paths(array $geometry): iterable
    {
        $walk = function (array $part, int $depth) use (&$walk): iterable {
            if ($depth === 1) {
                yield $part;
            } else {
                foreach ($part as $child) {
                    yield from $walk($child, $depth - 1);
                }
            }
        };
        $depth = self::DEPTH[$geometry['type']];

        return $depth === 0 ? [[$geometry['coordinates']]] : $walk($geometry['coordinates'], $depth);
    }

    private static function point(mixed $p): array
    {
        is_array($p) && isset($p[0], $p[1]) && (is_int($p[0]) || is_float($p[0])) && (is_int($p[1]) || is_float($p[1])) || throw new BadShape('with a coordinate that is not a number');
        abs($p[0]) <= 180 && abs($p[1]) <= 90 || throw new BadShape('outside the Earth (longitude -180 to 180, latitude -90 to 90)');

        return [(float) $p[0], (float) $p[1]];
    }

    private static function line(mixed $line): array
    {
        $points = self::distinct($line);
        count($points) >= 2 || throw new BadShape('with a line of a single point');

        return $points;
    }

    private static function polygon(mixed $rings): array
    {
        is_array($rings) && $rings !== [] || throw new BadShape('without coordinates');

        return array_map(function (mixed $ring) {
            $points = self::distinct($ring);
            count($points) >= 4 || throw new BadShape('with an area of less than three corners');
            $points[0] === $points[count($points) - 1] || throw new BadShape('with an outline that is not closed');

            return $points;
        }, array_values($rings));
    }

    private static function distinct(mixed $path): array
    {
        is_array($path) || throw new BadShape('without coordinates');
        $points = [];
        $last = null;
        foreach ($path as $p) {
            $p = self::point($p);
            if ($p !== $last) {
                $points[] = $last = $p;
            }
        }

        return $points;
    }

    private static function pack(int $type, array $c): string
    {
        $head = "\1".pack('V', $type);

        return match ($type) {
            1 => $head.pack('ee', $c[0], $c[1]),
            2 => $head.self::packPath($c),
            3 => $head.pack('V', count($c)).implode('', array_map(self::packPath(...), $c)),
            default => $head.pack('V', count($c)).implode('', array_map(fn (array $part) => self::pack($type - 3, $part), $c)),
        };
    }

    private static function packPath(array $points): string
    {
        $bytes = pack('V', count($points));
        foreach (array_chunk($points, 1000) as $chunk) {
            $bytes .= pack('e*', ...array_merge(...$chunk));
        }

        return $bytes;
    }

    private static function thin(array $points, float $tolerance, int $decimals, bool $closed): ?array
    {
        $last = count($points) - 1;
        $keep = [0 => true, $last => true];
        $cos = cos(deg2rad($points[0][1]));
        $stack = [[0, $last]];
        while ($stack !== []) {
            [$from, $to] = array_pop($stack);
            [$ax, $ay] = $points[$from];
            [$dx, $dy] = [($points[$to][0] - $ax) * $cos, $points[$to][1] - $ay];
            $length = $dx ** 2 + $dy ** 2;
            [$far, $index] = [$tolerance ** 2, null];
            for ($i = $from + 1; $i < $to; $i++) {
                [$x, $y] = [($points[$i][0] - $ax) * $cos, $points[$i][1] - $ay];
                $t = $length > 0 ? max(0, min(1, ($x * $dx + $y * $dy) / $length)) : 0;
                $distance = ($x - $t * $dx) ** 2 + ($y - $t * $dy) ** 2;
                if ($distance > $far) {
                    [$far, $index] = [$distance, $i];
                }
            }
            if ($index !== null) {
                $keep[$index] = true;
                $stack[] = [$from, $index];
                $stack[] = [$index, $to];
            }
        }
        if ($closed && count($keep) < 4) {
            return null;
        }
        ksort($keep);

        return array_map(fn (int $i) => [round($points[$i][0], $decimals), round($points[$i][1], $decimals)], array_keys($keep));
    }
}
