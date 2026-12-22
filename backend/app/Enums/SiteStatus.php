<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Monitoring status of a sampling site.
 */
enum SiteStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Inactive = 'inactive';
    case Decommissioned = 'decommissioned';
}
