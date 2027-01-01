<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum LaboratoryType: string
{
    use HasLabels;

    case Internal = 'internal';
    case External = 'external';
    case University = 'university';
    case Government = 'government';
    case Private = 'private';
}
