<?php

namespace App\Support\Tenancy;

use App\Models\HeavyMetal;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SpatialAnalysis;
use App\Models\SupportAccess;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\Metals\MetalUsage;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The only place in the application that looks past the current organization. Every
 * method has one narrow purpose, returns finished results (never a query that could be
 * extended), and can only read. Add a method here instead of removing the scope elsewhere;
 * a test fails when another file does that.
 */
final class AcrossOrganizations
{
    /** The user's own active memberships, for the switcher. @return Collection<int, OrganizationMember> */
    public static function membershipsOf(User $user): Collection
    {
        return self::read(fn () => $user->memberships()->active()->whereHas('organization')->with('organization')->get());
    }

    /**
     * The platform's list of organizations: the records themselves with a member count
     * and whether there is an Owner. No people, no research data.
     *
     * @param  Builder<Organization>  $organizations
     */
    public static function organizationList(Builder $organizations, bool $withoutOwnerOnly, int $perPage): LengthAwarePaginator
    {
        return self::read(fn () => $organizations
            ->withExists('activeOwners as has_owner')
            ->withCount(['members as members_count' => fn (Builder $q) => $q->active()])
            ->when($withoutOwnerOnly, fn (Builder $q) => $q->whereDoesntHave('activeOwners'))
            ->paginate($perPage));
    }

    /** Whether a standard metal is used in any organization; then its symbol and element stay. Only yes or no, not where. */
    public static function usesMetal(HeavyMetal $metal): bool
    {
        return self::read(fn () => app(MetalUsage::class)->keeps($metal) !== []);
    }

    /** The holder of an invitation link does not have an organization yet: which one is it for? */
    public static function organizationOfInvitation(string $tokenHash): ?int
    {
        return self::read(fn () => UserInvitation::query()->where('token_hash', $tokenHash)->value('organization_id'));
    }

    /** The running support visit of a platform administrator. */
    public static function supportVisitOf(User $user): ?SupportAccess
    {
        return self::read(fn () => SupportAccess::query()->running()->where('user_id', $user->getKey())->with('organization')->latest('id')->first());
    }

    /** Visits whose time is over but that nobody ended. @return Collection<int, SupportAccess> */
    public static function overdueSupportVisits(): Collection
    {
        return self::read(fn () => SupportAccess::query()->whereNull('ended_at')->where('expires_at', '<=', now())->with(['organization', 'user'])->get());
    }

    /**
     * Live analyses made with a shared map layer or a limit of a shared standard, so they can be calculated again when it changes.
     *
     * @return array<int, list<int>> organization => IDs of analyses
     */
    public static function spatialAnalysesUsing(string $key): array
    {
        return self::read(fn () => SpatialAnalysis::query()->where('mode', 'live')->whereNull('archived_at')->whereJsonContains('depends_on', $key)
            ->get(['id', 'organization_id'])->groupBy('organization_id')->map(fn ($rows) => $rows->modelKeys())->all());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $query
     * @return T
     */
    private static function read(Closure $query): mixed
    {
        return TenantContext::current()->readEverything($query);
    }
}
