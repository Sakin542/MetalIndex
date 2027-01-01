<?php

namespace App\Enums;

/** What became of one container of a transfer. */
enum ItemResult: string
{
    case Accepted = 'accepted';
    case Problem = 'problem';
    case Rejected = 'rejected';
    case Refused = 'refused';
    case Missing = 'missing';
    case Cancelled = 'cancelled';
    case Lost = 'lost';

    /** What a laboratory answers for a container that arrived. */
    public const OF_LABORATORY = [self::Accepted, self::Problem, self::Rejected];

    public function label(): string
    {
        return $this === self::Problem ? 'Accepted with a problem' : ucfirst($this->value);
    }

    public function needsReason(): bool
    {
        return $this !== self::Accepted && $this !== self::Missing;
    }
}
