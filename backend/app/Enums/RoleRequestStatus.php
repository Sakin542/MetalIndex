<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum RoleRequestStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
