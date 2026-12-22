<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Category of an environmental standard or reference-value set.
 */
enum StandardType: string
{
    use HasLabels;

    case DrinkingWater = 'drinking_water';
    case SurfaceWater = 'surface_water';
    case Groundwater = 'groundwater';
    case WaterQuality = 'water_quality';
    case SoilQuality = 'soil_quality';
    case SedimentQuality = 'sediment_quality';
    case GeochemicalBackground = 'geochemical_background';
    case Other = 'other';
}
