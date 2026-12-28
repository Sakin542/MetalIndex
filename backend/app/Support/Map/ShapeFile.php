<?php

namespace App\Support\Map;

use Generator;
use RuntimeException;

/**
 * Reads the Shapefiles that the import command downloads (.shp with its .dbf, UTF-8,
 * WGS 84). Not for uploads.
 *
 * shortcut: only points, lines and polygons without height, which is all Geofabrik has.
 */
final class ShapeFile
{
    /**
     * @param  string  $path  Without extension
     * @param  array{float, float, float, float}|null  $box  West, south, east, north: shapes outside are left out
     * @return Generator<int, array{properties: array<string, string>, geometry: array|null}>
     */
    public static function features(string $path, ?array $box = null): Generator
    {
        $projection = (string) @file_get_contents($path.'.prj');
        preg_match('/^GEOGCS\["(GCS_WGS_1984|WGS 84)"/', $projection) === 1 || throw new RuntimeException(basename($path).' is not in WGS 84.');
        $shp = fopen($path.'.shp', 'rb');
        $dbf = fopen($path.'.dbf', 'rb');
        ($shp && $dbf) || throw new RuntimeException(basename($path).' is missing. Run the download command first.');
        try {
            unpack('N', (string) fread($shp, 100))[1] === 9994 || throw new RuntimeException(basename($path).' is not a Shapefile.');
            [$total, $length, $fields] = self::header($dbf);
            for ($i = 0; $i < $total; $i++) {
                $row = (string) fread($dbf, $length);
                $head = (string) fread($shp, 8);
                strlen($row) === $length && strlen($head) === 8 || throw new RuntimeException(basename($path).' ends too early. Download it again.');
                $body = (string) fread($shp, unpack('N', $head, 4)[1] * 2);
                if ($box !== null && ! self::touches($body, $box)) {
                    continue;
                }
                $values = [];
                foreach ($fields as [$name, $offset, $size]) {
                    $values[$name] = trim(substr($row, $offset, $size));
                }
                yield $i => ['properties' => $values, 'geometry' => self::geometry($body)];
            }
        } finally {
            fclose($shp);
            fclose($dbf);
        }
    }

    public static function count(string $path): int
    {
        return (int) (unpack('V', (string) @file_get_contents($path.'.dbf', offset: 4, length: 4))[1] ?? 0);
    }

    /** @param  resource  $dbf  @return array{int, int, list<array{string, int, int}>} */
    private static function header($dbf): array
    {
        ['total' => $total, 'header' => $header, 'length' => $length] = unpack('Vtotal/vheader/vlength', (string) fread($dbf, 32), 4);
        $fields = [];
        $offset = 1; // the first byte says whether the row is deleted
        for ($i = 32; $i < $header - 1; $i += 32) {
            $field = (string) fread($dbf, 32);
            if ($field[0] === "\r") {
                break;
            }
            $size = ord($field[16]);
            $fields[] = [rtrim(substr($field, 0, 11), "\0"), $offset, $size];
            $offset += $size;
        }
        fseek($dbf, $header);

        return [$total, $length, $fields];
    }

    /** Lines and polygons start with the box around them. */
    private static function touches(string $body, array $box): bool
    {
        if (strlen($body) < 36) {
            return false;
        }
        [1 => $w, 2 => $s, 3 => $e, 4 => $n] = unpack('e4', $body, 4);

        return $w <= $box[2] && $e >= $box[0] && $s <= $box[3] && $n >= $box[1];
    }

    private static function geometry(string $body): ?array
    {
        $type = unpack('V', $body)[1];
        if ($type === 0) {
            return null;
        }
        if ($type === 1) {
            return ['type' => 'Point', 'coordinates' => array_values(unpack('e2', $body, 4))];
        }
        in_array($type, [3, 5], true) || throw new RuntimeException("Shape type {$type} is not supported.");
        [1 => $partCount, 2 => $pointCount] = unpack('V2', $body, 36);
        $starts = [...array_values(unpack("V{$partCount}", $body, 44)), $pointCount];
        $flat = unpack('e'.($pointCount * 2), $body, 44 + 4 * $partCount);
        $parts = [];
        for ($p = 0; $p < $partCount; $p++) {
            $part = [];
            for ($i = $starts[$p]; $i < $starts[$p + 1]; $i++) {
                $part[] = [$flat[2 * $i + 1], $flat[2 * $i + 2]];
            }
            $parts[] = $part;
        }
        if ($type === 3) {
            return count($parts) === 1 ? ['type' => 'LineString', 'coordinates' => $parts[0]] : ['type' => 'MultiLineString', 'coordinates' => $parts];
        }

        return self::polygons(array_merge(...array_map(self::untouched(...), $parts)));
    }

    /**
     * A ring that comes back to one of its corners is invalid. Cut there it becomes several rings with the same area:
     * an own part when it runs on in the same direction, a hole when it runs the other way.
     *
     * @return list<array>
     */
    private static function untouched(array $ring): array
    {
        [$rings, $path, $seen] = [[], [], []];
        foreach ($ring as $point) {
            $key = "{$point[0]} {$point[1]}";
            if (isset($seen[$key])) {
                $loop = array_splice($path, $seen[$key]);
                foreach ($loop as [$x, $y]) {
                    unset($seen["{$x} {$y}"]);
                }
                if (count($loop) >= 3) {
                    $rings[] = [...$loop, $point];
                }
            }
            $seen[$key] = count($path);
            $path[] = $point;
        }

        return $rings === [] ? [$ring] : $rings; // too small: counted and reported by the loader
    }

    /** Outer rings run clockwise, holes the other way; a hole belongs to the ring around it. */
    private static function polygons(array $rings): array
    {
        if (count($rings) === 1) {
            return ['type' => 'Polygon', 'coordinates' => $rings];
        }
        [$outer, $holes] = [[], []];
        foreach ($rings as $ring) {
            $area = 0.0;
            for ($i = 1, $n = count($ring); $i < $n; $i++) {
                $area += ($ring[$i][0] - $ring[$i - 1][0]) * ($ring[$i][1] + $ring[$i - 1][1]);
            }
            $area >= 0 ? $outer[] = [$ring] : $holes[] = $ring;
        }
        if ($outer === []) {
            return ['type' => 'Polygon', 'coordinates' => [$holes[0]]];
        }
        foreach ($holes as $hole) {
            $owner = 0;
            foreach (count($outer) === 1 ? [] : $outer as $i => $polygon) {
                if (self::inside($polygon[0], $hole[0]) && self::inside($polygon[0], $hole[intdiv(count($hole), 2)])) {
                    $owner = $i;
                    break;
                }
            }
            $outer[$owner][] = $hole;
        }

        return count($outer) === 1 ? ['type' => 'Polygon', 'coordinates' => $outer[0]] : ['type' => 'MultiPolygon', 'coordinates' => $outer];
    }

    /** On the edge counts as inside: a hole may touch the ring around it. */
    private static function inside(array $ring, array $point): bool
    {
        [$x, $y] = $point;
        $inside = false;
        for ($i = 1, $n = count($ring); $i < $n; $i++) {
            [[$ax, $ay], [$bx, $by]] = [$ring[$i - 1], $ring[$i]];
            if (($ax === $x && $ay === $y)) {
                return true;
            }
            if ($ay > $y !== $by > $y && $x < ($bx - $ax) * ($y - $ay) / ($by - $ay) + $ax) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
