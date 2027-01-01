<?php

namespace App\Enums;

/** Every allowed change of a transfer is in next(); nothing else decides about it. */
enum TransferState: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case InTransit = 'in_transit';
    case PartlyReceived = 'partly_received';
    case Received = 'received';
    case Refused = 'refused';
    case Cancelled = 'cancelled';

    /** Its containers are locked, unless completed_at is set (partly accepted). */
    public const MOVING = [self::Sent, self::InTransit, self::PartlyReceived];

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Sent, self::Cancelled],
            self::Sent => [self::InTransit, self::PartlyReceived, self::Received, self::Refused, self::Cancelled],
            self::InTransit => [self::PartlyReceived, self::Received, self::Refused],
            self::PartlyReceived => [self::PartlyReceived, self::Received],
            self::Received, self::Refused, self::Cancelled => [],
        };
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
