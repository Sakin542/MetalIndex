<?php

namespace App\Support\Organizations;

use App\Enums\OrganizationPermission as Permission;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SupportAccess;
use App\Models\Team;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * What one user may do in one organization. The only place where that is decided:
 * route binding, policies, services and API resources all ask this class.
 *
 * Rights come from the active membership, read from the database for every request.
 * A platform Admin needs none and has the rights of an Owner in every organization.
 * During a support visit (SupportAccessService) an Admin only reads there.
 */
final class OrganizationAccess
{
    private const REQUEST_KEY = 'organization_access';

    /** @var list<int>|null */
    private ?array $headOf = null;

    private function __construct(
        public readonly User $user,
        public readonly Organization $organization,
        public readonly ?OrganizationMember $membership,
        public readonly ?SupportAccess $support,
        /** A platform Admin who is not on a read-only visit. */
        public readonly bool $administers,
    ) {}

    public static function for(User $user, Organization $organization): self
    {
        return TenantContext::current()->run($organization, function () use ($user, $organization) {
            $membership = OrganizationMember::query()->where('user_id', $user->getKey())->active()->first();
            $membership?->setRelation('organization', $organization)->setRelation('user', $user);
            $support = $membership === null && $user->hasPermission('organizations.view')
                ? SupportAccess::query()->running()->where('user_id', $user->getKey())->first() : null;

            return new self($user, $organization, $membership, $support, $support === null && $user->isAdmin());
        });
    }

    /** Set by the middleware `tenant` for the rest of the request. */
    public static function remember(Request $request, self $access): void
    {
        $request->attributes->set(self::REQUEST_KEY, $access);
    }

    /** Whether this person can see anything inside the organization. */
    public function isInside(): bool
    {
        return $this->administers || $this->membership !== null || $this->support !== null;
    }

    /** Members of a suspended organization are locked out; platform administrators are not. */
    public function mayEnter(): bool
    {
        return $this->administers || $this->support !== null || ($this->membership !== null && $this->organization->status !== OrganizationStatus::Suspended);
    }

    /**
     * Resolves {organization} in a route. Behind the middleware `tenant` it is the current
     * organization. The few routes without it (logo, and what platform administrators do
     * from their list) are for members and platform administrators; everybody else gets
     * the same 404 as for one that does not exist, so IDs cannot be probed.
     */
    public static function bind(Request $request, string $id): Organization
    {
        if ($request->attributes->has(self::REQUEST_KEY)) {
            return self::current($request)->organization;
        }

        $organization = ctype_digit($id) ? Organization::query()->find($id) : null;
        $user = $request->user();
        $access = $organization === null || $user === null ? null : self::for($user, $organization);

        if ($access === null || (! $access->isInside() && ! $user->hasPermission('organizations.view'))) {
            throw (new ModelNotFoundException)->setModel(Organization::class, [$id]);
        }

        self::remember($request, $access);

        return $organization;
    }

    /** The access checked for the current route. */
    public static function current(Request $request): self
    {
        return $request->attributes->get(self::REQUEST_KEY);
    }

    public function role(): ?OrganizationRole
    {
        return $this->administers ? OrganizationRole::Owner : $this->membership?->role;
    }

    public function can(Permission $permission): bool
    {
        return $this->check($permission)->allowed();
    }

    public function check(Permission $permission): Response
    {
        if ($this->support !== null) {
            return $permission->isReadOnly() ? Response::allow() : self::denied();
        }

        return $this->role()?->has($permission) ? $this->allowUnlessReadOnly($permission) : self::denied();
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values(array_map(fn (Permission $p) => $p->value, array_filter(Permission::cases(), $this->can(...))));
    }

    /** Email addresses, former members, invitations, activity: whoever runs the people side, and a support visit. */
    public function seesMemberDetails(): bool
    {
        return $this->role()?->has(Permission::UpdateMembers) || $this->support !== null;
    }

    /** Whether this person may change or remove that member. */
    public function checkMember(Permission $permission, OrganizationMember $member): Response
    {
        $allowed = $this->check($permission);

        return match (true) {
            $allowed->denied() => $allowed,
            $member->is($this->membership) => Response::deny('You cannot change your own membership here. Use "Leave organization" instead.'),
            $member->role->isHigherThan($this->role()) => Response::deny('Only an Owner can change or remove an Owner.'),
            default => Response::allow(),
        };
    }

    public function mayGive(OrganizationRole $role): bool
    {
        return $this->role() !== null && ! $role->isHigherThan($this->role());
    }

    /** Whether an invitation this person sent earlier is still backed by their rights. */
    public function mayStillInviteAs(OrganizationRole $role): bool
    {
        if ($role === OrganizationRole::Owner) {
            // Only ever sent by a platform Admin, for an organization without an Owner.
            return $this->organization->isActive()
                && $this->user->hasPermission('organizations.update')
                && ! $this->inside(fn () => $this->organization->activeOwners()->exists());
        }

        return $this->can(Permission::InviteMembers) && $this->mayGive($role);
    }

    /** Teams of this department (null: of no department). */
    public function checkTeamsOf(?int $departmentId): Response
    {
        if ($this->role() === OrganizationRole::DepartmentHead && $departmentId !== null && in_array($departmentId, $this->headOf(), true)) {
            return $this->allowUnlessReadOnly();
        }

        return $this->check(Permission::ManageTeams);
    }

    /** Details, people and leader of a team: whoever manages it, and its leader. */
    public function checkEditTeam(Team $team): Response
    {
        $leads = $this->membership !== null && $team->loadMissing('leaders')->leaders->contains($this->membership);

        return $leads ? $this->allowUnlessReadOnly() : $this->checkTeamsOf($team->department_id);
    }

    /** Any team at all; which department is checked when the team is saved. */
    public function checkCreateTeams(): Response
    {
        return $this->role() === OrganizationRole::DepartmentHead && $this->headOf() !== []
            ? $this->allowUnlessReadOnly()
            : $this->check(Permission::ManageTeams);
    }

    /** @return list<int> Departments this person is the head of. */
    public function headOf(): array
    {
        return $this->headOf ??= $this->inside(fn () => Department::query()->where('head_user_id', $this->user->getKey())->pluck('id')->all());
    }

    /** For actions that need no permission, only a place in the organization. */
    public function allowUnlessReadOnly(?Permission $permission = null): Response
    {
        return match (true) {
            $this->membership === null && ! $this->administers => self::denied(),
            $this->organization->isActive(), $permission?->isReadOnly() === true => Response::allow(),
            default => Response::deny("This organization is {$this->organization->status->value}, so nothing in it can be changed."),
        };
    }

    private function inside(\Closure $query): mixed
    {
        return TenantContext::current()->run($this->organization, $query);
    }

    private static function denied(): Response
    {
        return Response::deny('Your role in this organization does not allow this.');
    }
}
