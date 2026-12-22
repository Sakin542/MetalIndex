<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Outcome of one index calculation. Older results are superseded, never overwritten.
 */
enum CalculationStatus: string
{
    use HasLabels;

    case Completed = 'completed';
    case Failed = 'failed';
    case Superseded = 'superseded';
}
