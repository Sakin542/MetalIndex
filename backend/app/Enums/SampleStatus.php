<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Where a sample is on its way from the plan to the result. Every allowed change is in
 * next(); nothing else in the application decides about it.
 */
enum SampleStatus: string
{
    use HasLabels;

    case Planned = 'planned';
    case Collected = 'collected';
    case Stored = 'stored';
    case Sent = 'sent_to_laboratory';
    case Received = 'received';
    case InAnalysis = 'in_analysis';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Lost = 'lost';
    case Damaged = 'damaged';
    case Cancelled = 'cancelled';
    case Disposed = 'disposed';

    /** What people set themselves. The others follow from a transfer or the work of the laboratory. */
    public const BY_HAND = [self::Planned, self::Collected, self::Stored, self::Cancelled, self::Lost, self::Damaged];

    /** Something went wrong with it. */
    public const PROBLEMS = [self::Rejected, self::Lost, self::Damaged];

    /** The holding time still matters. */
    public const HOLDING = [self::Collected, self::Stored, self::Sent, self::Received];

    public function label(): string
    {
        return $this === self::Sent ? 'Sent to Laboratory' : ucwords(str_replace('_', ' ', $this->value));
    }

    /** @return list<self> Forward only; going back one status is SampleStatuses::before() */
    public function next(): array
    {
        return match ($this) {
            self::Planned => [self::Collected, self::Cancelled],
            self::Collected => [self::Stored, self::Sent, self::Lost, self::Damaged, self::Cancelled, self::Disposed],
            self::Stored => [self::Sent, self::Lost, self::Damaged, self::Cancelled, self::Disposed],
            self::Sent => [self::Received, self::Rejected, self::Lost, self::Damaged],
            // Back on the road when a laboratory hands it to another one.
            self::Received => [self::InAnalysis, self::Sent, self::Rejected, self::Lost, self::Damaged, self::Disposed],
            self::InAnalysis => [self::Completed, self::Lost, self::Damaged],
            self::Completed, self::Rejected, self::Damaged => [self::Disposed],
            self::Lost, self::Cancelled, self::Disposed => [],
        };
    }

    /** Where its containers can take it, see SampleState. What people or results said about it stays. */
    public function followsCustodyTo(self $to): bool
    {
        return $to !== $this && match ($this) {
            self::Collected, self::Stored, self::Sent, self::Received, self::InAnalysis, self::Rejected, self::Lost, self::Disposed => $to !== self::Completed,
            self::Completed, self::Damaged => $to === self::Disposed,
            self::Planned, self::Cancelled => false,
        };
    }

    public function needsReason(): bool
    {
        return in_array($this, [...self::PROBLEMS, self::Cancelled, self::Disposed], true);
    }
}
