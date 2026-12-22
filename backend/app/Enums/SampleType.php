<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of environmental sample. Each type belongs to one environmental medium.
 */
enum SampleType: string
{
    use HasLabels;

    case DrinkingWater = 'drinking_water';
    case SurfaceWater = 'surface_water';
    case Groundwater = 'groundwater';
    case Wastewater = 'wastewater';
    case Soil = 'soil';
    case Sediment = 'sediment';
    case Other = 'other';

    /** Environmental medium the sample type belongs to. */
    public function medium(): EnvironmentalMedium
    {
        return match ($this) {
            self::DrinkingWater, self::SurfaceWater, self::Groundwater, self::Wastewater => EnvironmentalMedium::Water,
            self::Soil => EnvironmentalMedium::Soil,
            self::Sediment => EnvironmentalMedium::Sediment,
            self::Other => EnvironmentalMedium::Other,
        };
    }
}
