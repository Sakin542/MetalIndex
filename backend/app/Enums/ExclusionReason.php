<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Why no sample can be taken in a zone. */
enum ExclusionReason: string
{
    use HasLabels;

    case Building = 'building';
    case Restricted = 'restricted';
    case Unsafe = 'unsafe';
    case NoPermission = 'no_permission';
    case Other = 'other';
}
