<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Where the coordinates of a site come from. */
enum CoordinateSource: string
{
    use HasLabels;

    case Gps = 'gps';
    case Phone = 'phone';
    case Map = 'map';
    case Imported = 'imported';
    case Manual = 'manual';
}
