<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** How far an objective of a project is. */
enum ObjectiveStatus: string
{
    use HasLabels;

    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Achieved = 'achieved';
    case Dropped = 'dropped';
}
