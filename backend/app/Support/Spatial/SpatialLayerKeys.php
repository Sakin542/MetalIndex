<?php

namespace App\Support\Spatial;

use App\Services\Map\Surroundings;

/** The names analyses use for system layers: those of the nearest-feature list, and codes of layers. */
final class SpatialLayerKeys
{
    /** Code of the layer, e.g. river => waterways. */
    public static function code(string $key): string
    {
        return Surroundings::NEAREST[$key][1] ?? $key;
    }

    public static function label(string $key): string
    {
        return Surroundings::NEAREST[$key][0] ?? $key;
    }

    /** @return list<string>|null NULL: every class of the layer */
    public static function classes(string $key): ?array
    {
        return Surroundings::NEAREST[$key][2] ?? null;
    }
}
