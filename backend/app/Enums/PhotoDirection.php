<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Where the camera looks. */
enum PhotoDirection: string
{
    use HasLabels;

    case North = 'north';
    case South = 'south';
    case East = 'east';
    case West = 'west';
    case CloseUp = 'close_up';
}
