<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of a research project.
 */
enum ProjectStatus: string
{
    use HasLabels;

    case Draft = 'draft';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Archived = 'archived';

    /** Nothing in a closed project can be changed: not its plan, not its records, not its files. */
    public const CLOSED = [self::Completed, self::Archived];

    public function isClosed(): bool
    {
        return in_array($this, self::CLOSED, true);
    }

    /** Where it can go with POST /projects/{id}/status. Archiving and restoring are actions of their own. @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Active],
            self::Active => [self::OnHold, self::Completed],
            self::OnHold => [self::Active, self::Completed],
            self::Completed => [self::Active],
            self::Archived => [],
        };
    }

    /** Putting a project on hold and reopening a completed one are explained. */
    public function needsReason(self $next): bool
    {
        return $next === self::OnHold || $this === self::Completed;
    }

    public function canBeArchived(): bool
    {
        return in_array($this, [self::Draft, self::OnHold, self::Completed], true);
    }
}
