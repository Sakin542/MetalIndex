<?php

namespace App\Support\Projects;

use App\Enums\LaboratoryRole;
use App\Enums\OrganizationRole;
use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Exceptions\ApiException;
use App\Models\LaboratoryMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Which projects of the current organization one person can see, and in which they can
 * work. Everything that belongs to a project (sites, samples, measurements, analyses,
 * reports, files) follows this.
 *
 * In a completed or archived project nobody works, manages or reviews: it is read-only.
 * Sampling sites, plans and samples are read-only in a project on hold as well.
 */
final class ProjectAccess
{
    private const WORKING = [ProjectMemberRole::Manager, ProjectMemberRole::Researcher, ProjectMemberRole::Analyst];

    private ?bool $seesAll = null;

    /** @var array<int, ?ProjectMemberRole>|null Own role in each project */
    private ?array $roles = null;

    /** @var array<int, LaboratoryRole>|null Own role in each laboratory, today */
    private ?array $laboratories = null;

    /** @var array<int, ProjectStatus>|null Projects on hold, completed and archived */
    private ?array $stopped = null;

    /** @var array<string, int>|null Permissions of the platform role */
    private ?array $permissions = null;

    private function __construct(
        public readonly User $user,
        public readonly OrganizationAccess $organization,
    ) {}

    public static function for(User $user): self
    {
        return new self($user, OrganizationAccess::for($user, TenantContext::current()->organization()));
    }

    /** One object per request: it remembers the projects and roles it looked up. Ask for a fresh one after changing them. */
    public static function ofRequest(Request $request, bool $fresh = false): self
    {
        if ($fresh || ! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, self::for($request->user()));
        }

        return $request->attributes->get(self::class);
    }

    /** Owners, Organization Admins, platform administrators, a support visit, and active members with projects.view_all. */
    public function seesAll(): bool
    {
        return $this->seesAll ??= $this->runsOrganization()
            || $this->organization->support !== null
            || ($this->organization->membership !== null && $this->user->hasPermission('projects.view_all'));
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

    /** Whether the person may see the project itself. A laboratory gets a sample without its project. */
    public function seesProject(int $projectId): bool
    {
        return $this->seesAll() || $this->roleIn($projectId) !== null;
    }

    /** The laboratories this person belongs to. Whoever runs the organization is not limited by it. @return list<int> */
    public function laboratoryIds(): array
    {
        return array_keys($this->laboratoryRoles());
    }

    /** Ended memberships, and those that begin later, do not count. @return array<int, LaboratoryRole> */
    public function laboratoryRoles(): array
    {
        return $this->laboratories ??= $this->organization->membership === null ? [] : LaboratoryMember::query()->where('open_user_id', $this->user->getKey())->with('laboratory:id,organization_id,timezone')->get()
            ->filter(fn (LaboratoryMember $m) => $m->isCurrent())->mapWithKeys(fn (LaboratoryMember $m) => [$m->laboratory_id => $m->role])->all();
    }

    /** Where this person handles samples. @return list<int> */
    public function workLaboratoryIds(): array
    {
        return array_keys(array_filter($this->laboratoryRoles(), fn (LaboratoryRole $role) => in_array($role, LaboratoryRole::WORKING, true)));
    }

    /** Whether this person has a working role in the project, whatever its status: custody goes on after a project is closed. */
    public function partOf(int $projectId): bool
    {
        return $this->organization->allowUnlessReadOnly()->allowed() && ($this->runsOrganization() || in_array($this->roleIn($projectId), self::WORKING, true));
    }

    /** Whether this person works in the project, not only looks at it. */
    public function worksIn(?int $projectId): bool
    {
        if (! $this->isOpen($projectId)) {
            return false;
        }

        return $this->runsOrganization() || ($projectId !== null && $this->roleIn($projectId) !== null && in_array($this->roleIn($projectId), self::WORKING, true));
    }

    /** Whether this person looks after the records of others in the project, e.g. their files and notes. */
    public function manages(int $projectId): bool
    {
        return $this->isOpen($projectId) && ($this->runsOrganization() || $this->leads($projectId));
    }

    /**
     * A Project Manager of the project: changes the project itself, its plan, people and status.
     * Owners and Organization Admins see it and name a manager; to change it they join as one.
     * A platform administrator is manager everywhere.
     */
    public function leads(int $projectId): bool
    {
        return $this->organization->allowUnlessReadOnly()->allowed()
            && ($this->organization->administers || $this->roleIn($projectId) === ProjectMemberRole::Manager);
    }

    /** Whether anything can be written: the organization is active and the project is not closed. */
    public function isOpen(?int $projectId): bool
    {
        return $this->organization->allowUnlessReadOnly()->allowed() && $this->closedAs($projectId) === null;
    }

    /** "completed" or "archived"; null while the project is open. */
    public function closedAs(?int $projectId): ?ProjectStatus
    {
        $status = $this->stoppedAs($projectId);

        return $status?->isClosed() ? $status : null;
    }

    /** Like closedAs(), and also "on hold". */
    public function stoppedAs(?int $projectId): ?ProjectStatus
    {
        $this->stopped ??= Project::query()->withTrashed()->whereIn('status', [ProjectStatus::OnHold, ...ProjectStatus::CLOSED])->pluck('status', 'id')->all();

        return $projectId === null ? null : ($this->stopped[$projectId] ?? null);
    }

    /**
     * Projects in which the person also sees notes about access and safety; NULL: in all of
     * them. Viewers of a project, and people with the platform role Viewer, do not.
     *
     * @return list<int>|null
     */
    public function internalProjects(): ?array
    {
        if ($this->runsOrganization() || $this->organization->support !== null) {
            return null;
        }
        $this->roleIn(0); // reads the roles

        return $this->may('unapproved_data.view') ? array_keys(array_filter($this->roles, fn (?ProjectMemberRole $role) => ! in_array($role, [null, ProjectMemberRole::Viewer], true))) : [];
    }

    public function seesInternal(int $projectId): bool
    {
        $projects = $this->internalProjects();

        return $projects === null || in_array($projectId, $projects, true);
    }

    /** 409 when the project is closed, whoever asks; otherwise 403 with this message. */
    public function refuse(?int $projectId, string $message = 'Your role in this project does not allow this.'): never
    {
        $closed = $this->closedAs($projectId);

        throw $closed === null ? ApiException::forbidden($message) : ApiException::conflict(self::readOnly($closed));
    }

    public static function readOnly(ProjectStatus $status): string
    {
        return $status === ProjectStatus::OnHold
            ? 'This project is on hold, so its sampling sites, plans, samples and spatial analyses cannot be changed.'
            : "This project is {$status->value}, so nothing in it can be changed.";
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
            && $this->isOpen($projectId));
    }

    /** A permission of the platform role; Owners and Organization Admins need none in their organization. */
    public function may(string $permission): bool
    {
        return $this->runsOrganization() || isset(($this->permissions ??= $this->user->permissionSlugs()->flip()->all())[$permission]);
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
