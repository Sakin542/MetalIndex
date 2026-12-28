<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What a spatial analysis calculates. */
enum SpatialKind: string
{
    use HasLabels;

    case Distribution = 'distribution';
    case Heatmap = 'heatmap';
    case Hotspots = 'hotspots';
    case Buffers = 'buffers';
    case Distance = 'distance';
    case Interpolation = 'interpolation';
    case Contours = 'contours';
    case Zones = 'zones';

    public function label(): string
    {
        return ['distribution' => 'Spatial distribution', 'heatmap' => 'Heatmap', 'hotspots' => 'Hotspots', 'buffers' => 'Buffers', 'distance' => 'Distance to features',
            'interpolation' => 'Interpolated surface', 'contours' => 'Contour lines', 'zones' => 'Pollution zones'][$this->value];
    }

    /** Quick ones have a queue of their own, so they never wait behind a long one. */
    public function queue(): string
    {
        return in_array($this, [self::Distribution, self::Heatmap, self::Buffers, self::Distance], true) ? 'spatial-fast' : 'spatial';
    }

    /** Whether values between the sites are estimated. */
    public function hasSurface(): bool
    {
        return in_array($this, [self::Interpolation, self::Contours, self::Zones], true);
    }
}
