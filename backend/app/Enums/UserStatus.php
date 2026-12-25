<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Account status, checked at login and on every authenticated request.
 *
 * pending:     registered, email address not verified yet (may sign in, but
 *              routes behind `verified` stay closed)
 * suspended:   blocked, optionally until users.suspended_until
 * deactivated: blocked until an administrator activates the account again
 */
enum UserStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';
}
