<?php

namespace App\Enums;

/** What a container is doing. Who has it stands next to it: a person, a storage place or somebody outside. */
enum CustodyState: string
{
    case Held = 'held';
    case Stored = 'stored';
    case Received = 'received';
    case InAnalysis = 'in_analysis';
    case Rejected = 'rejected';
    case UsedUp = 'used_up';
    case Lost = 'lost';
    case Disposed = 'disposed';

    /** Nobody has it any more. */
    public const ENDED = [self::UsedUp, self::Lost, self::Disposed];

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function isEnded(): bool
    {
        return in_array($this, self::ENDED, true);
    }
}
