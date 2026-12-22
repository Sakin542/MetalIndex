<?php

namespace App\Enums;

/**
 * Account status, checked at login. Suspended accounts cannot sign in.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
