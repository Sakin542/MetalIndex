<?php

namespace App\Services\Organizations;

use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Runs every change in an organization one after the other: the row of the
 * organization is locked first, then the rights of the actor are read again. Two
 * Owners who remove each other at the same moment are therefore handled in turn,
 * and the second one is refused.
 */
final class OrganizationTransaction
{
    /**
     * @template T
     *
     * @param  Closure(Organization, User, OrganizationAccess): T  $callback
     * @return T
     */
    public static function run(User $actor, Organization $organization, Closure $callback): mixed
    {
        return DB::transaction(function () use ($actor, $organization, $callback) {
            // Must stay the first query: MySQL fixes what a transaction sees at its first plain read.
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->getKey());
            $freshActor = User::query()->findOrFail($actor->getKey());

            if ($freshActor->isBlocked()) {
                throw ApiException::forbidden('Your account can no longer make this change.');
            }

            return TenantContext::current()->run($locked, fn () => $callback($locked, $freshActor, OrganizationAccess::for($freshActor, $locked)));
        });
    }

    /**
     * Same, after checking an ability of App\Policies\OrganizationPolicy again.
     *
     * @template T
     *
     * @param  Closure(Organization, User, OrganizationAccess): T  $callback
     * @return T
     */
    public static function authorized(string $ability, User $actor, Organization $organization, Closure $callback): mixed
    {
        return self::run($actor, $organization, function (Organization $locked, User $freshActor, OrganizationAccess $access) use ($ability, $callback) {
            Gate::forUser($freshActor)->authorize($ability, $locked);

            return $callback($locked, $freshActor, $access);
        });
    }

    /** A membership ID from a request body: it must be an active member of this organization. */
    public static function activeMember(Organization $organization, int $id, string $field): OrganizationMember
    {
        $member = $organization->members()->with('user')->active()->find($id);

        if ($member === null) {
            throw ValidationException::withMessages([$field => ['Choose an active member of this organization.']]);
        }

        return $member->setRelation('organization', $organization);
    }

    /** A department ID from a request body: it must be an active department of this organization. */
    public static function activeDepartmentId(Organization $organization, ?int $id, string $field = 'department_id'): ?int
    {
        if ($id !== null && ! $organization->departments()->where('status', 'active')->whereKey($id)->exists()) {
            throw ValidationException::withMessages([$field => ['Choose an active department of this organization.']]);
        }

        return $id;
    }
}
