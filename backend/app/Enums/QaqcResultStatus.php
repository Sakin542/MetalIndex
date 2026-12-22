<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Outcome of a quality-control check.
 */
enum QaqcResultStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Pass = 'pass';
    case Warning = 'warning';
    case Fail = 'fail';
}
