<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Whether a standard is current.
 */
enum StandardStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';
}
