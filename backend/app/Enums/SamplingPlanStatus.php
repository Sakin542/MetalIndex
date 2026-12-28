<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum SamplingPlanStatus: string
{
    use HasLabels;

    case Draft = 'draft';
    case Approved = 'approved';
    /** A newer version was approved. */
    case Superseded = 'superseded';
    case Archived = 'archived';
}
