<?php

namespace App\Enums;

/** What happened to a container. When each of them is allowed: App\Support\Custody\CustodyRules. */
enum CustodyEventType: string
{
    case Collected = 'collected';
    case Taken = 'taken';
    case Moved = 'moved';
    case Stored = 'stored';
    case Checked = 'checked';
    case Sealed = 'sealed';
    case Sent = 'sent';
    case PickedUp = 'picked_up';
    case Accepted = 'accepted';
    case Refused = 'refused';
    case Cancelled = 'cancelled';
    case Missing = 'missing';
    case Received = 'received';
    case Rejected = 'rejected';
    case AnalysisStarted = 'analysis_started';
    case AnalysisReturned = 'analysis_returned';
    case UsedUp = 'used_up';
    case SubSampled = 'sub_sampled';
    case HoldSet = 'hold_set';
    case HoldReleased = 'hold_released';
    case Lost = 'lost';
    case Disposed = 'disposed';

    /** What a person writes down with a scan. The others follow from a transfer, the laboratory, storage or a disposal. */
    public const BY_HAND = [self::Taken, self::Moved, self::Stored, self::Checked];

    public function label(): string
    {
        return match ($this) {
            self::Taken => 'Taken into custody', self::Moved => 'Moved to location', self::Stored => 'Placed in storage', self::Sealed => 'Custody seal applied',
            self::Sent => 'Sent, waiting for acceptance', self::PickedUp => 'Picked up by the carrier', self::Refused => 'Refused by the receiver', self::Cancelled => 'Transfer cancelled',
            self::Missing => 'Not found on arrival', self::Received => 'Received by the laboratory', self::Rejected => 'Rejected by the laboratory', self::AnalysisStarted => 'Taken for analysis',
            self::AnalysisReturned => 'Returned from analysis', self::UsedUp => 'Used up in analysis', self::SubSampled => 'Sub-sample created', self::HoldSet => 'Marked: do not dispose',
            self::HoldReleased => 'Hold removed', self::Disposed => 'Disposed of', default => ucfirst($this->value),
        };
    }

    public function needsLocation(): bool
    {
        return in_array($this, [self::Moved, self::Stored], true);
    }
}
