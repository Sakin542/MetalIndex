<?php

namespace App\Services\Projects;

use App\Enums\ProjectMemberRole;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Services\Research\Notifier;
use App\Support\Projects\ProjectAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The people of a project. It always keeps a Project Manager who can work. */
class ProjectMembers
{
    public function __construct(private readonly ProjectHistory $history, private readonly Notifier $notifier) {}

    /**
     * Adds an active member of the organization, or changes somebody who is in the project.
     *
     * @param  array{responsibility?: string|null, joined_at?: string|null}  $details
     */
    public function save(User $actor, Project $project, User $person, ProjectMemberRole $role, array $details): void
    {
        ProjectTransaction::run($actor, $project, 'manageMembers', function (Project $project) use ($actor, $person, $role, $details) {
            if ($role !== ProjectMemberRole::Manager && ! ProjectAccess::for($actor)->leads($project->id)) {
                throw ApiException::forbidden('You can name a Project Manager here. The Project Manager adds the other people.');
            }
            if ($role === ProjectMemberRole::Manager && ! ProjectAccess::for($person)->may('projects.update')) {
                throw ValidationException::withMessages(['member_role' => ["{$person->name} has an account role that cannot manage projects. They can request the role Project Manager first."]]);
            }

            $before = $project->members()->find($person->id)?->pivot;
            if ($before === null) {
                $project->members()->attach($person->id, ['joined_at' => now(), ...$details, 'member_role' => $role->value]);
            } else {
                $role === ProjectMemberRole::Manager || $this->keepManager($project, $person);
                $project->members()->updateExistingPivot($person->id, [...$details, 'member_role' => $role->value]);
            }
            $this->syncLead($project);

            $describe = fn ($row) => $row === null ? null : ['role' => $row->member_role, 'responsibility' => $row->responsibility, 'joined_at' => $row->joined_at === null ? null : substr($row->joined_at, 0, 10)];
            [$old, $new] = [$describe($before), $describe($project->members()->find($person->id)->pivot)];
            if ($old !== $new) {
                $this->history->add($project, $before === null ? 'member_added' : 'member_changed', ($before === null ? 'Added ' : 'Changed ').$person->name,
                    $old === null ? null : array_diff_assoc($old, $new), $old === null ? array_filter($new) : array_diff_assoc($new, $old));
            }
            if ($before === null && ! $person->is($actor)) {
                DB::afterCommit(fn () => $this->notifier->send($person, 'project_member', "You are now in the project {$project->name}", "Your role: {$role->label()}", "/dashboard/projects/{$project->id}"));
            }
        });
    }

    /** Access ends at once. What the person did, and their name on it, stays. */
    public function remove(User $actor, Project $project, int $userId): void
    {
        ProjectTransaction::run($actor, $project, 'manageMembers', function (Project $project) use ($actor, $userId) {
            ProjectAccess::for($actor)->leads($project->id) || throw ApiException::forbidden('Only a Project Manager can remove people from the project.');
            $person = $project->members()->findOrFail($userId);
            $person->pivot->member_role === ProjectMemberRole::Manager->value && $this->keepManager($project, $person);

            $project->members()->detach($person->id);
            $this->syncLead($project);
            ProjectTask::query()->where('project_id', $project->id)->where('assigned_to', $person->id)->where('status', 'open')->get()->each->update(['assigned_to' => null]);
            $this->history->add($project, 'member_removed', "Removed {$person->name}", ['role' => $person->pivot->member_role]);
        });
    }

    /** Checked while the row of the project is locked: two managers who remove each other are handled in turn. */
    private function keepManager(Project $project, User $without): void
    {
        $project->activeManagers()->where('users.id', '!=', $without->id)->exists()
            || throw ApiException::unprocessable('A project needs at least one active Project Manager. Name another one first.');
    }

    /** projects.project_manager_id is the manager shown first; it follows the list of people. */
    private function syncLead(Project $project): void
    {
        $managers = $project->activeManagers()->orderBy('project_user.id')->pluck('users.id');

        if ($managers->isNotEmpty() && ! $managers->contains($project->project_manager_id)) {
            Project::query()->whereKey($project->id)->update(['project_manager_id' => $managers->first()]);
        }
    }
}
