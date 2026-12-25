<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Lifecycle of departments and research teams. */
enum ActiveStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Archived = 'archived';
}
