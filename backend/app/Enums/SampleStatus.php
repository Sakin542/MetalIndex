<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Custody and processing state of a sample.
 */
enum SampleStatus: string
{
    use HasLabels;

    case Collected = 'collected';
    case InTransit = 'in_transit';
    case Received = 'received';
    case InAnalysis = 'in_analysis';
    case Analyzed = 'analyzed';
    case Rejected = 'rejected';
    case Archived = 'archived';
}
