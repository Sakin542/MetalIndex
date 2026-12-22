<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Physical setting of a sampling site.
 */
enum SiteType: string
{
    use HasLabels;

    case River = 'river';
    case Lake = 'lake';
    case Pond = 'pond';
    case Reservoir = 'reservoir';
    case Groundwater = 'groundwater';
    case Well = 'well';
    case Wetland = 'wetland';
    case Coastal = 'coastal';
    case AgriculturalField = 'agricultural_field';
    case IndustrialArea = 'industrial_area';
    case UrbanArea = 'urban_area';
    case MiningArea = 'mining_area';
    case Other = 'other';
}
