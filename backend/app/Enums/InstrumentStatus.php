<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Operational state of an instrument.
 */
enum InstrumentStatus: string
{
    use HasLabels;

    case Operational = 'operational';
    case Maintenance = 'maintenance';
    case Calibration = 'calibration';
    case OutOfService = 'out_of_service';
    case Retired = 'retired';
}
