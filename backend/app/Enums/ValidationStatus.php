<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Review state of a measurement. Approved measurements become immutable.
 */
enum ValidationStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Approved = 'approved';
    case Flagged = 'flagged';
    case Rejected = 'rejected';
}
