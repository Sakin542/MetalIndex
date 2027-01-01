<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum InstrumentLogKind: string
{
    use HasLabels;

    case Use = 'use';
    case Calibration = 'calibration';
    case Maintenance = 'maintenance';
    case Fault = 'fault';
    case Repair = 'repair';
    case State = 'state';

    /** What a person writes down; the others follow from what they do. */
    public const BY_HAND = [self::Use, self::Fault, self::Repair];
}
