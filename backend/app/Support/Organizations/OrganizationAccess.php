<?php

namespace App\Support\Organizations;

use App\Enums\OrganizationPermission as Permission;
use App\Enums\OrganizationRole;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * What one user may do in one organization. The only place where that is decided:
 * route binding, policies, services and API resources all ask this class.
 *
 * Rights come from the active membership, read from the database for every request.
 * A platform Admin has a few on top (PLATFORM) through organizations.* permissions.
 */
final class OrganizationAccess
{
    private const REQUEST_KEY = 'organization_access';

    /** Organization permission => platform permission that also allows it. */
    private const PLATFORM = [
        'organization.view' => 'organizations.view',
        'members.view' => 'organizations.view',
        'organization.update' => 'organizations.update',
        'organization.archive' => 'organizations.delete',
    ];

    /** @var array<string, bool> */
    private array $platform = [];

    /** @var list<int>|null */
    private ?array $headOf = null;

    private function __construct(
        public readonly User $user,
        public readonly Organization $organization,
        public readonly ?OrganizationMember $membership,
    ) {}

    public static function for(User $user, Organization $organization): self
    {
        $membership = OrganizationMember::query()->ofOrganization($organization)
            ->where('user_id', $user->getKey())->active()->first();
        $membership?->setRelation('organization', $organization)->setRelation('user', $user);

        return new self($user, $organization, $membership);
    }

    /**
     * Resolves {organization} in a route. An organization the user has no access to
     * gives the same 404 as one that does not exist, before anything below it is
     * looked up, so IDs cannot be probed.
     */
    public static function bind(Request $request, string $id): Organization
    {
        $organization = ctype_digit($id) ? Organization::query()->find($id) : null;
        $user = $request->user();
        $access = $organization === null || $user === null ? null : self::for($user, $organization);

        if ($access === null || ($access->membership === null && ! $access->platform('organizations.view'))) {
            throw (new ModelNotFoundException)->setModel(Organization::class, [$id]);
        }

        $request->attributes->set(self::REQUEST_KEY, $access);

        return $organization;
    }

    /** The access checked for the current route. */
    public static function current(Request $request): self
    {
        return $request->attributes->get(self::REQUEST_KEY);
    }

    public function role(): ?OrganizationRole
    {
        return $this->membership?->role;
    }

    public function can(Permission $permission): bool
    {
        return $this->check($permission)->allowed();
    }

    public function check(Permission $permission): Response
    {
        $byPlatform = self::PLATFORM[$permission->value] ?? null;

        if ($byPlatform !== null && $this->platform($byPlatform)) {
            return Response::allow();
        }

        return $this->role()?->has($permission) ? $this->allowUnlessReadOnly($permission) : self::denied();
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_values(array_map(fn (Permission $p) => $p->value, array_filter(Permission::cases(), $this->can(...))));
    }

    /** A right of the platform Admin, independent of any membership. */
    public function platform(string $permission): bool
    {
        return $this->platform[$permission] ??= $this->user->hasPermission($permission);
    }

    /** Runs the people side (Owner, Organization Admin) or watches over it (platform Admin). */
    public function seesMemberDetails(): bool
    {
        return $this->role()?->has(Permission::UpdateMembers) || $this->platform('organizations.view');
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
                && $this->platform('organizations.update')
                && ! $this->organization->activeOwners()->exists();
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
        return $this->headOf ??= Department::query()->ofOrganization($this->organization)
            ->where('head_user_id', $this->user->getKey())->pluck('id')->all();
    }

    /** For actions that need no permission, only membership, e.g. leaving. */
    public function allowUnlessReadOnly(?Permission $permission = null): Response
    {
        return match (true) {
            $this->membership === null => self::denied(),
            $this->organization->isActive(), $permission?->isReadOnly() === true => Response::allow(),
            default => Response::deny("This organization is {$this->organization->status->value}, so nothing in it can be changed."),
        };
    }

    private static function denied(): Response
    {
        return Response::deny('Your role in this organization does not allow this.');
    }
}
