<?php

namespace App\Repositories;

use App\Enums\ActiveStatus;
use App\Enums\MembershipStatus;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Team;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Reads organizations and what belongs to them. Everything below an organization starts from it. */
class OrganizationRepository
{
    /** @param  array<string, mixed>  $filters */
    public function organizations(array $filters, int $perPage): LengthAwarePaginator
    {
        $organizations = Organization::query()
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', $this->term($search))->orWhere('code', 'like', $this->term($search))))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('organization_type', $type))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy('name')->orderBy('id');

        return AcrossOrganizations::organizationList($organizations, ($filters['owner'] ?? null) === 'missing', $perPage)->withQueryString();
    }

    /**
     * Memberships that give access now, for the switcher.
     *
     * @return Collection<int, OrganizationMember>
     */
    public function membershipsOf(User $user): Collection
    {
        return AcrossOrganizations::membershipsOf($user)
            ->sortBy(fn (OrganizationMember $m) => mb_strtolower($m->organization->name))->values();
    }

    /** @return array{members: int, departments: int, teams: int, pending_invitations: int|null} */
    public function counts(OrganizationAccess $access): array
    {
        $organization = $access->organization;

        return [
            'members' => $organization->members()->active()->count(),
            'departments' => $organization->departments()->where('status', ActiveStatus::Active)->count(),
            'teams' => $organization->teams()->where('status', ActiveStatus::Active)->count(),
            'pending_invitations' => $access->seesMemberDetails() ? $organization->invitations()->withStatus('pending')->count() : null,
        ];
    }

    /** @return array{members: int, projects: int, storage_bytes: int} */
    public function usage(Organization $organization): array
    {
        return [
            'members' => $organization->currentMembers()->count(),
            'projects' => $organization->projects()->count(),
            'storage_bytes' => TenantFiles::usedBytes(),
        ];
    }

    /**
     * People without the right to manage members see active members only, and cannot
     * find out an email address through the search.
     *
     * @param  array<string, mixed>  $filters
     * @return Relation<OrganizationMember, Organization, mixed>
     */
    public function members(OrganizationAccess $access, array $filters): Relation
    {
        $details = $access->seesMemberDetails();
        $status = $filters['status'] ?? null;

        return $access->organization->members()->with(['user', 'department'])
            ->whereIn('status', match (true) {
                $status !== null => [$status],
                $details => MembershipStatus::current(),
                default => [MembershipStatus::Active],
            })
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->whereHas('user', fn (Builder $u) => $u
                ->where(fn (Builder $w) => $w->where('name', 'like', $this->term($search))
                    ->when($details, fn (Builder $e) => $e->orWhere('email', 'like', $this->term($search))))))
            ->when($filters['role'] ?? null, fn (Builder $q, string $role) => $q->where('role', $role))
            ->when($filters['department'] ?? null, fn (Builder $q, $id) => $q->where('department_id', $id))
            ->when($filters['team'] ?? null, fn (Builder $q, $id) => $q->whereHas('teams', fn (Builder $t) => $t->whereKey($id)))
            ->orderBy($this->memberName())->orderBy('id');
    }

    /** @param  array<string, mixed>  $filters */
    public function invitations(Organization $organization, array $filters): Relation
    {
        return $organization->invitations()->with(['role', 'inviter', 'department'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->withStatus($status))
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where('email', 'like', $this->term($search)))
            ->latest('id');
    }

    /** @param  array<string, mixed>  $filters */
    public function departments(Organization $organization, array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->filterByName($organization->departments(), $filters)
            ->withCount(['currentMembers as members_count', 'activeTeams as teams_count'])
            ->paginate($perPage)->withQueryString();
        $this->loadHeads($organization, $page->getCollection());

        return $page;
    }

    public function department(Organization $organization, Department $department): Department
    {
        $department->loadCount(['currentMembers as members_count', 'activeTeams as teams_count']);
        $this->loadHeads($organization, new Collection([$department]));

        return $department;
    }

    /** @param  array<string, mixed>  $filters */
    public function teams(OrganizationAccess $access, array $filters): Relation
    {
        return $this->filterByName($access->organization->teams(), $filters)
            ->with(['department', 'leaders.user'])->withCount('members')
            ->when($filters['department'] ?? null, fn (Builder $q, $id) => $q->where('department_id', $id))
            ->when($filters['mine'] ?? false, fn (Builder $q) => $q
                ->whereHas('members', fn (Builder $m) => $m->whereKey($access->membership?->getKey() ?? 0)));
    }

    public function team(Team $team): Team
    {
        return $team->load(['department', 'leaders.user'])->loadCount('members');
    }

    /** The leader first. */
    public function teamMembers(Team $team): Relation
    {
        return $team->members()->with(['user', 'department'])
            ->orderByRaw("case when team_members.role = 'leader' then 0 else 1 end")
            ->orderBy($this->memberName())->orderBy('organization_members.id');
    }

    /** @return Builder<ActivityLog> */
    public function activity(Organization $organization): Builder
    {
        return $organization->activityLogs()->with('user')->latest('id')->getQuery();
    }

    /** Sets `headMember` (the membership of the head) on each department, with one query. */
    private function loadHeads(Organization $organization, Collection $departments): void
    {
        $heads = $organization->members()->with('user')
            ->whereIn('user_id', $departments->pluck('head_user_id')->filter())->get()->keyBy('user_id');
        $departments->each(fn (Department $d) => $d->setRelation('headMember', $heads->get($d->head_user_id)));
    }

    private function filterByName(Relation $query, array $filters): Relation
    {
        return $query
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where('name', 'like', $this->term($search)))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy('name')->orderBy('id');
    }

    private function memberName(): Builder
    {
        return User::withTrashed()->select('name')->whereColumn('users.id', 'organization_members.user_id');
    }

    private function term(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
