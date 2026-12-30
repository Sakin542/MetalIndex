<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** How far the work at one site of a visit is. Without a row it is not started. */
enum FieldSiteStatus: string
{
    use HasLabels;

    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Skipped = 'skipped';
}
