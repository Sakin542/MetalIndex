<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Suspended and archived organizations are read-only for their members. */
enum OrganizationStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';
}
