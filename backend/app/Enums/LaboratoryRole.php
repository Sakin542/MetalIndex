<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What a person does in one laboratory. It gives nothing outside of it. */
enum LaboratoryRole: string
{
    use HasLabels;

    case Manager = 'manager';
    case Analyst = 'analyst';
    case Quality = 'quality';
    case ReadOnly = 'read_only';

    /** They handle samples: receive, store and analyse. */
    public const WORKING = [self::Manager, self::Analyst];
}
