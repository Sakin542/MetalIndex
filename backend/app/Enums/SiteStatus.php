<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Archiving and restoring are actions of their own; the others are set in the form. */
enum SiteStatus: string
{
    use HasLabels;

    case Planned = 'planned';
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';
}
