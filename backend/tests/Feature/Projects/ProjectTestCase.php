<?php

namespace Tests\Feature\Projects;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use App\Models\ProjectStudyArea;
use App\Models\User;
use Tests\Feature\Research\ResearchTestCase;

/** River study: an active project with one manager, researcher, analyst and viewer, that has all it needs. */
abstract class ProjectTestCase extends ResearchTestCase
{
    protected string $path;

    protected User $reviewer;

    protected ProjectObjective $objective;

    protected ProjectMilestone $milestone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project->update(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $this->project->members()->attach(($this->reviewer = $this->user(UserRole::Researcher))->id, ['member_role' => 'reviewer']);
        $this->member(user: $this->reviewer);
        $this->objective = ProjectObjective::factory()->create(['project_id' => $this->project->id, 'position' => 1]);
        ProjectStudyArea::factory()->create(['project_id' => $this->project->id]);
        $this->milestone = ProjectMilestone::factory()->create(['project_id' => $this->project->id]);
        $this->path = "/projects/{$this->project->id}";
    }

    protected function setStatus(string $status): void
    {
        $this->project->refresh()->forceFill(['status' => $status, 'status_before_archive' => $status === 'archived' ? 'on_hold' : null])->save();
    }

    protected function draft(array $values = []): int
    {
        return $this->ask('POST', '/projects', ['name' => 'New study', ...$values])->assertCreated()->json('data.id');
    }

    protected function version(): int
    {
        return Project::query()->findOrFail($this->project->id)->version;
    }

    /** A new member of the organization who is not in the project. */
    protected function newcomer(?User $user = null, OrganizationRole $role = OrganizationRole::Member): User
    {
        $user ??= $this->user(UserRole::ProjectManager);
        $this->member($role, user: $user);

        return $user;
    }
}
