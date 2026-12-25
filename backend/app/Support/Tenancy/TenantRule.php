<?php

namespace App\Support\Tenancy;

use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * "exists" and "unique" inside the current organization. Laravel's own rules query the
 * table directly, without the scope of the model, and would see every organization.
 */
final class TenantRule
{
    /** @param  class-string<Model>  $model */
    public static function exists(string $model, string $column = 'id'): Exists
    {
        return Rule::exists((new $model)->getTable(), $column)->where('organization_id', self::id());
    }

    /** @param  class-string<Model>  $model */
    public static function unique(string $model, string $column): Unique
    {
        return Rule::unique((new $model)->getTable(), $column)->where('organization_id', self::id());
    }

    /** A user ID from a request: an active member of the current organization. */
    public static function memberUser(): Exists
    {
        return Rule::exists('organization_members', 'user_id')->where('organization_id', self::id())->where('status', MembershipStatus::Active->value);
    }

    private static function id(): int
    {
        return TenantContext::current()->requireId(self::class);
    }
}
