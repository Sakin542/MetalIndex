<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** The decision about a point. Whether it was moved follows from its original position. */
enum PlanPointStatus: string
{
    use HasLabels;

    case Suggested = 'suggested';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    /** Rejected, and another point stands for it. */
    case Replaced = 'replaced';

    /** @return list<self> Points that count for the plan */
    public static function used(): array
    {
        return [self::Suggested, self::Accepted];
    }
}
