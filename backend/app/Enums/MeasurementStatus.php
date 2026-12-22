<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * State of a laboratory measurement.
 */
enum MeasurementStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Completed = 'completed';
    case Repeated = 'repeated';
    case Invalid = 'invalid';
}
