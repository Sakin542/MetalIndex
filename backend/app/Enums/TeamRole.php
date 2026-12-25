<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum TeamRole: string
{
    use HasLabels;

    case Leader = 'leader';
    case Member = 'member';
}
