<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** How far a visit is. "Overdue" is not a status: it follows from the last day of the visit. */
enum VisitStatus: string
{
    use HasLabels;

    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Missed = 'missed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Planned, self::InProgress];
    }

    public function needsReason(): bool
    {
        return in_array($this, [self::Missed, self::Cancelled], true);
    }
}
