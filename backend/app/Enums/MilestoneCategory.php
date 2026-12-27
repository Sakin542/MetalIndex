<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Phase of the study a milestone belongs to. */
enum MilestoneCategory: string
{
    use HasLabels;

    case Planning = 'planning';
    case Sampling = 'sampling';
    case Laboratory = 'laboratory';
    case Analysis = 'analysis';
    case Reporting = 'reporting';
}
