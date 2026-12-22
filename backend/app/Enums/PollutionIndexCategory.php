<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of pollution index.
 */
enum PollutionIndexCategory: string
{
    use HasLabels;

    case WaterQuality = 'water_quality';
    case Contamination = 'contamination';
    case Enrichment = 'enrichment';
    case Accumulation = 'accumulation';
    case Composite = 'composite';
    case Custom = 'custom';
}
