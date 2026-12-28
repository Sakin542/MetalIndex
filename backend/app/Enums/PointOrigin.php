<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Where a point of a sampling plan comes from. */
enum PointOrigin: string
{
    use HasLabels;

    case Generated = 'generated';
    case Manual = 'manual';
    /** Suggested for one of the largest gaps */
    case Gap = 'gap';
    case Replacement = 'replacement';
}
