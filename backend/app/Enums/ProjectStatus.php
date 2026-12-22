<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of a research project.
 */
enum ProjectStatus: string
{
    use HasLabels;

    case Planning = 'planning';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Archived = 'archived';
}
