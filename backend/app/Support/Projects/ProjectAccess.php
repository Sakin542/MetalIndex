<?php

namespace App\Support\Projects;

use App\Enums\OrganizationRole;
use App\Enums\ProjectMemberRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which projects of the current organization one person can see, and in which they can
 * work. Everything that belongs to a project (sites, samples, measurements, analyses,
 * reports, files) follows this.
 */
final class ProjectAccess
{
    private const WORKING = [ProjectMemberRole::Manager, ProjectMemberRole::Researcher, ProjectMemberRole::Analyst];

    private ?bool $seesAll = null;

    /** @var array<int, ?ProjectMemberRole>|null Own role in each project */
    private ?array $roles = null;

    private function __construct(
        public readonly User $user,
        public readonly OrganizationAccess $organization,
    ) {}

    public static function for(User $user): self
    {
        return new self($user, OrganizationAccess::for($user, TenantContext::current()->organization()));
    }

    /** Owners, Organization Admins, a support visit, and active members with projects.view_all. */
    public function seesAll(): bool
    {
        return $this->seesAll ??= $this->runsOrganization()
            || $this->organization->support !== null
            // The Admin role holds every permission; in an organization an Admin is an ordinary member.
            || ($this->organization->membership !== null && ! $this->user->isAdmin() && $this->user->hasPermission('projects.view_all'));
    }

    public function runsOrganization(): bool
    {
        return in_array($this->organization->role(), [OrganizationRole::Owner, OrganizationRole::Admin], true);
    }

    /** @param  Builder<Project>  $query */
    public function limitProjects(Builder $query): void
    {
        if (! $this->seesAll()) {
            $query->whereIn($query->qualifyColumn('id'), $this->ownProjectIds());
        }
    }

    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  list<string>  $through  Relations to the project; empty: the table has project_id.
     */
    public function limitRecords(Builder $query, array $through = [], bool $withoutProject = false): void
    {
        if ($this->seesAll()) {
            return;
        }
        if ($through === []) {
            $query->whereIn($query->qualifyColumn('project_id'), $this->ownProjectIds());

            return;
        }

        $query->where(function (Builder $any) use ($through, $withoutProject) {
            foreach ($through as $relation) {
                $any->orWhereHas($relation, fn (Builder $record) => $this->limitRecords($record, $record->getModel()->projectPath()));
            }
            if ($withoutProject) {
                $any->orWhere(function (Builder $none) use ($through) {
                    foreach ($through as $relation) {
                        $none->whereNull($none->getModel()->{$relation}()->getQualifiedForeignKeyName());
                    }
                });
            }
        });
    }

    public function sees(Project $project): bool
    {
        return Project::query()->withTrashed()->whereKey($project->getKey())->visibleTo($this->user)->exists();
    }

    /** Whether this person works in the project, not only looks at it. */
    public function worksIn(?int $projectId): bool
    {
        if (! $this->organization->allowUnlessReadOnly()->allowed()) {
            return false;
        }

        return $this->runsOrganization() || ($projectId !== null && $this->roleIn($projectId) !== null && in_array($this->roleIn($projectId), self::WORKING, true));
    }

    /** Whether this person may change the project itself and its people. */
    public function manages(int $projectId): bool
    {
        return $this->organization->allowUnlessReadOnly()->allowed()
            && ($this->runsOrganization() || $this->roleIn($projectId) === ProjectMemberRole::Manager);
    }

    public function roleIn(int $projectId): ?ProjectMemberRole
    {
        // Rows of former members do not count.
        $this->roles ??= $this->organization->membership === null ? [] : ProjectMember::query()->where('user_id', $this->user->getKey())
            ->pluck('member_role', 'project_id')->map(fn (string $role) => ProjectMemberRole::tryFrom($role))->all();

        return $this->roles[$projectId] ?? null;
    }

    /** Checking the work of others: whoever works in the project, and its reviewers. */
    public function reviewsIn(?int $projectId): bool
    {
        return $this->worksIn($projectId) || ($projectId !== null && $this->roleIn($projectId) === ProjectMemberRole::Reviewer
            && $this->organization->allowUnlessReadOnly()->allowed());
    }

    /** A permission of the platform role; Owners and Organization Admins need none in their organization. */
    public function may(string $permission): bool
    {
        return $this->runsOrganization() || $this->user->hasPermission($permission);
    }

    /** Whether results, reports and datasets that nobody approved yet are shown. */
    public function seesUnapproved(): bool
    {
        return $this->organization->support !== null || $this->may('unapproved_data.view');
    }

    /** Nothing for people without an active membership. @return Builder<ProjectMember> */
    private function ownProjectIds(): Builder
    {
        return ProjectMember::query()->select('project_user.project_id')->where('project_user.user_id', $this->user->getKey())
            ->when($this->organization->membership === null, fn (Builder $q) => $q->whereRaw('1 = 0'));
    }
}
