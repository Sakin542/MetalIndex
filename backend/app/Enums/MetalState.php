<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Only an active metal can be chosen for something new. Old records keep showing an archived one. */
enum MetalState: string
{
    use HasLabels;

    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';
}
