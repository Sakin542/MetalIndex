<?php

namespace App\Enums;

/**
 * Where a sample is, seen from the laboratory. It is worked out from the status of the sample
 * and never stored. A lost, damaged or cancelled sample has none: its own status says more,
 * and it does not say whether a laboratory ever had it.
 */
enum LaboratoryStatus: string
{
    case NotSent = 'not_sent';
    case InTransit = 'in_transit';
    case Received = 'received';
    case InAnalysis = 'in_analysis';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Disposed = 'disposed';

    /** @return list<SampleStatus> */
    public function statuses(): array
    {
        return match ($this) {
            self::NotSent => [SampleStatus::Planned, SampleStatus::Collected, SampleStatus::Stored],
            self::InTransit => [SampleStatus::Sent], self::Received => [SampleStatus::Received], self::InAnalysis => [SampleStatus::InAnalysis],
            self::Completed => [SampleStatus::Completed], self::Rejected => [SampleStatus::Rejected], self::Disposed => [SampleStatus::Disposed],
        };
    }

    public static function of(SampleStatus $status): ?self
    {
        foreach (self::cases() as $case) {
            if (in_array($status, $case->statuses(), true)) {
                return $case;
            }
        }

        return null;
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
