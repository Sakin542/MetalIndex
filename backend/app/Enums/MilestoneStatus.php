<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** How far a milestone is. "Overdue" is not a status: it follows from the due date. */
enum MilestoneStatus: string
{
    use HasLabels;

    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Planned, self::InProgress];
    }
}
