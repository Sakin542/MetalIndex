<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of quality-control check.
 */
enum QaqcRecordType: string
{
    use HasLabels;

    case Blank = 'blank';
    case Duplicate = 'duplicate';
    case CertifiedReferenceMaterial = 'certified_reference_material';
    case SpikeRecovery = 'spike_recovery';
    case CalibrationCheck = 'calibration_check';
    case LaboratoryControlSample = 'laboratory_control_sample';
    case Other = 'other';
}
