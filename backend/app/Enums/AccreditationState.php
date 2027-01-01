<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Worked out from the dates and the checks of people; never stored. */
enum AccreditationState: string
{
    use HasLabels;

    case Valid = 'valid';
    case EndsSoon = 'ends_soon';
    case Expired = 'expired';
    case Suspended = 'suspended';
    case Withdrawn = 'withdrawn';
    case NotChecked = 'not_checked';
}
