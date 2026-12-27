<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What a project takes samples of. */
enum ProjectEnvironment: string
{
    use HasLabels;

    case SurfaceWater = 'surface_water';
    case Groundwater = 'groundwater';
    case Soil = 'soil';
    case Sediment = 'sediment';
}
