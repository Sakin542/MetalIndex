<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of reference records (organizations, laboratories, analytical methods).
 */
enum RecordStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';
}
