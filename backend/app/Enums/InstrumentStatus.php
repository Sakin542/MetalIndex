<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * State of an instrument, as people write it down; no instrument is connected.
 * Every allowed change is in next().
 */
enum InstrumentStatus: string
{
    use HasLabels;

    case Available = 'available';
    case InUse = 'in_use';
    case Maintenance = 'maintenance';
    case OutOfService = 'out_of_service';
    case Retired = 'retired';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Available => [self::InUse, self::Maintenance, self::OutOfService, self::Retired],
            self::InUse => [self::Available, self::Maintenance, self::OutOfService],
            self::Maintenance => [self::Available, self::OutOfService, self::Retired],
            self::OutOfService => [self::Available, self::Maintenance, self::Retired],
            self::Retired => [],
        };
    }

    public function works(): bool
    {
        return in_array($this, [self::Available, self::InUse], true);
    }
}
