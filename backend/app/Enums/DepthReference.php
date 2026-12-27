<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** The surface from which a depth is measured. */
enum DepthReference: string
{
    use HasLabels;

    case Ground = 'ground';
    case Water = 'water';
    case Bed = 'bed';
}
