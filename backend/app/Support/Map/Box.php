<?php

namespace App\Support\Map;

/** A part of the map, as west,south,east,north. */
final class Box
{
    private function __construct(public readonly float $west, public readonly float $south, public readonly float $east, public readonly float $north) {}

    /** NULL when the text is not a box. */
    public static function parse(mixed $text): ?self
    {
        if (! is_string($text) || preg_match('/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/D', $text) !== 1) {
            return null;
        }
        [$w, $s, $e, $n] = array_map(floatval(...), explode(',', $text));
        // A map can be dragged past the edge of the world.
        [$w, $s, $e, $n] = [max(-180, $w), max(-90, $s), min(180, $e), min(90, $n)];

        return $w < $e && $s < $n ? new self($w, $s, $e, $n) : null;
    }

    public static function around(float $longitude, float $latitude, float $metres): self
    {
        $dy = $metres / 110_574;
        $dx = $metres / (111_320 * max(0.01, cos(deg2rad(min(89, abs($latitude) + $dy)))));

        return new self(max(-180, $longitude - $dx), max(-90, $latitude - $dy), min(180, $longitude + $dx), min(90, $latitude + $dy));
    }

    /** For ST_GeomFromText(?, 4326, 'axis-order=long-lat') */
    public function wkt(): string
    {
        return sprintf('POLYGON((%1$.7F %2$.7F,%3$.7F %2$.7F,%3$.7F %4$.7F,%1$.7F %4$.7F,%1$.7F %2$.7F))', $this->west, $this->south, $this->east, $this->north);
    }
}
