<?php

namespace App\Enums;

/** How a container looked when somebody had it in their hands. */
enum CustodyCondition: string
{
    case Good = 'good';
    case Damaged = 'damaged';
    case Leaking = 'leaking';
    case SealBroken = 'seal_broken';

    public const PROBLEMS = [self::Damaged, self::Leaking, self::SealBroken];

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function isProblem(): bool
    {
        return $this !== self::Good;
    }
}
