<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Only Active gives access to the organization. */
enum MembershipStatus: string
{
    use HasLabels;

    case Active = 'active';
    case Suspended = 'suspended';
    case Left = 'left';
    case Removed = 'removed';

    /** @return list<self> People who belong to the organization now, with or without access. */
    public static function current(): array
    {
        return [self::Active, self::Suspended];
    }

    public function isCurrent(): bool
    {
        return in_array($this, self::current(), true);
    }
}
