<?php

namespace App\Support\Sampling;

use App\Support\Projects\Boundary;
use App\Support\Sites\Coordinate;
use Illuminate\Validation\ValidationException;

/**
 * Areas, zones and lines of a plan, drawn or from a GeoJSON file: checked and cleaned.
 * Every shape is checked on its own by Boundary, so areas in one file may share a border.
 */
final class Shapes
{
    /** All shapes of one request */
    public const MAX_POINTS = 5000;

    public const MAX_BYTES = 2_000_000;

    public const MAX_ZONES = 200;

    /** One geometry of all areas in the file. @param  array<mixed>  $geojson  @return array{type: string, coordinates: array<mixed>} */
    public static function area(array $geojson, string $field = 'area'): array
    {
        self::checkSize($geojson, $field);

        return self::join(array_merge([], ...array_map(fn (array $shape) => self::polygons($shape['geometry'], $shape['label'], $field), self::features($geojson, $field))));
    }

    /**
     * The areas of a file, one for each value of a property, e.g. land_use.
     *
     * @param  array<mixed>  $geojson
     * @param  string|null  $property  Without it every shape is a zone of its own
     * @return list<array{name: string, geometry: array}>
     */
    public static function zones(array $geojson, ?string $property, string $field = 'file'): array
    {
        self::checkSize($geojson, $field);
        $zones = [];
        foreach (self::features($geojson, $field) as $i => $shape) {
            $value = $property === null ? ($shape['properties']['name'] ?? 'Zone '.($i + 1)) : ($shape['properties'][$property] ?? null);
            is_scalar($value) && self::text((string) $value) !== '' || self::fail($field, "{$shape['label']} has no value for \"{$property}\".");
            $name = self::text((string) $value);
            $key = $property === null ? $i : "={$name}";
            $zones[$key]['name'] = $name;
            $zones[$key]['polygons'] = [...($zones[$key]['polygons'] ?? []), ...self::polygons($shape['geometry'], $shape['label'], $field)];
        }
        count($zones) <= self::MAX_ZONES || self::fail($field, 'This file has '.count($zones).' zones. The limit is '.self::MAX_ZONES.'.');

        return array_values(array_map(fn (array $zone) => ['name' => $zone['name'], 'geometry' => self::join($zone['polygons'])], $zones));
    }

    /** One geometry of all lines in the file. @param  array<mixed>  $geojson  @return array{type: string, coordinates: array<mixed>} */
    public static function line(array $geojson, string $field = 'line'): array
    {
        self::checkSize($geojson, $field);
        $lines = [];
        foreach (self::features($geojson, $field) as ['geometry' => $geometry, 'label' => $label]) {
            $coordinates = $geometry['coordinates'] ?? null;
            in_array($geometry['type'] ?? null, ['LineString', 'MultiLineString'], true) && is_array($coordinates) || self::fail($field, "{$label} is not a line.");
            foreach ($geometry['type'] === 'LineString' ? [$coordinates] : $coordinates as $part) {
                is_array($part) || self::fail($field, "{$label} is not a valid line.");
                $points = array_map(fn ($point) => self::point($point, $label, $field), array_values($part));
                $points = array_values(array_filter($points, fn (array $p, int $i) => $i === 0 || $p !== $points[$i - 1], ARRAY_FILTER_USE_BOTH));
                count($points) >= 2 || self::fail($field, "{$label} needs at least two different points.");
                $lines[] = $points;
            }
        }
        $lines !== [] || self::fail($field, 'The file has no line.');

        return count($lines) === 1 ? ['type' => 'LineString', 'coordinates' => $lines[0]] : ['type' => 'MultiLineString', 'coordinates' => $lines];
    }

    /** A name from a file or form, as one line of plain text. */
    public static function text(string $value): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value)), 0, 100);
    }

    /** @return list<array{geometry: array<mixed>, properties: array<mixed>, label: string}> */
    private static function features(array $geojson, string $field): array
    {
        $type = $geojson['type'] ?? null;
        $features = match (true) {
            $type === 'FeatureCollection' && is_array($geojson['features'] ?? null) => array_values($geojson['features']),
            $type === 'Feature' => [$geojson],
            is_string($type) && isset($geojson['coordinates']) => [['geometry' => $geojson]],
            default => self::fail($field, 'This is not a GeoJSON file with areas or lines.'),
        };
        $features !== [] || self::fail($field, 'The file is empty.');
        $one = count($features) === 1;

        return array_map(function ($feature, int $i) use ($one, $field) {
            $label = $one ? 'The shape' : 'Shape '.($i + 1);
            is_array($feature) && is_array($feature['geometry'] ?? null) || self::fail($field, "{$label} has no geometry.");

            return ['geometry' => $feature['geometry'], 'properties' => is_array($feature['properties'] ?? null) ? $feature['properties'] : [], 'label' => $label];
        }, $features, array_keys($features));
    }

    /** @return list<array<mixed>> Polygons with their holes */
    private static function polygons(array $geometry, string $label, string $field): array
    {
        $type = $geometry['type'] ?? null;
        $coordinates = $geometry['coordinates'] ?? null;
        in_array($type, ['Polygon', 'MultiPolygon'], true) || self::fail($field, "{$label} is not an area. Use polygons.");
        is_array($coordinates) && $coordinates !== [] || self::fail($field, "{$label} has no coordinates.");
        try {
            return array_map(fn ($polygon) => Boundary::from(['type' => 'Polygon', 'coordinates' => is_array($polygon) ? array_values($polygon) : []])->toArray()['coordinates'], $type === 'Polygon' ? [$coordinates] : array_values($coordinates));
        } catch (ValidationException $e) {
            self::fail($field, "{$label}: {$e->validator->errors()->first()}");
        }
    }

    /** @param  list<array<mixed>>  $polygons */
    private static function join(array $polygons): array
    {
        return count($polygons) === 1 ? ['type' => 'Polygon', 'coordinates' => $polygons[0]] : ['type' => 'MultiPolygon', 'coordinates' => $polygons];
    }

    /** @return array{float, float} */
    private static function point(mixed $point, string $label, string $field): array
    {
        $number = fn ($value) => is_int($value) || is_float($value);
        is_array($point) && $number($point[0] ?? null) && $number($point[1] ?? null) || self::fail($field, "{$label}: every point needs a longitude and a latitude, as numbers.");
        abs($point[0]) <= 180 && abs($point[1]) <= 90 || self::fail($field, "{$label}: a point is outside the Earth. GeoJSON writes the longitude first.");

        return [(float) Coordinate::format((float) $point[0]), (float) Coordinate::format((float) $point[1])];
    }

    private static function checkSize(array $geojson, string $field): void
    {
        strlen((string) json_encode($geojson)) <= self::MAX_BYTES || self::fail($field, 'The shapes are too large. The limit is 2 MB.');
        $points = 0;
        // A point is an array that starts with a number.
        $count = function (array $value) use (&$count, &$points) {
            isset($value[0]) && (is_int($value[0]) || is_float($value[0])) ? $points++ : array_map(fn ($inner) => is_array($inner) ? $count($inner) : null, $value);
        };
        $count($geojson);
        $points <= self::MAX_POINTS || self::fail($field, 'The shapes have '.number_format($points).' points. The limit is '.number_format(self::MAX_POINTS).'. Simplify them first.');
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
