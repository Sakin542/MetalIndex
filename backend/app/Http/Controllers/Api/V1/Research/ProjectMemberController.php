<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums\MeasurementStatus;
use App\Enums\MembershipStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\ValidationStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Measurement;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\QAQCRecord;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Research\Notifier;
use App\Support\Research\Workflow;
use App\Support\Tenancy\TenantRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The people of a project. Names and roles only; contact details are on the members page. */
class ProjectMemberController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly Notifier $notifier)
    {
        parent::__construct($activity);
    }

    /** GET /projects/{id}/members */
    public function index(int $id): JsonResponse
    {
        /** @var Project $project */
        $project = $this->find('projects', $id);
        $this->requireView('projects.view');

        return ApiResponse::success($project->members()->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'member_role' => $u->pivot->member_role, 'joined_at' => $u->pivot->joined_at,
        ])->all());
    }

    /** GET /projects/{id}/candidates?search=: active members of the organization who are not in the project. */
    public function candidates(Request $request, int $id): JsonResponse
    {
        $project = $this->managed($id);
        $search = (string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '');

        return ApiResponse::success(User::query()->whereIn('id', OrganizationMember::query()->where('status', MembershipStatus::Active)->select('user_id'))
            ->whereNotIn('id', $project->members()->pluck('users.id'))->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('name')->limit(50)->get(['id', 'name'])->map->only(['id', 'name'])->all());
    }

    /** POST /projects/{id}/members: adds a person, or changes the role of one who is in it. */
    public function store(Request $request, int $id): JsonResponse
    {
        $project = $this->managed($id);
        $values = $request->validate(['user_id' => ['required', 'integer', TenantRule::memberUser()], 'member_role' => ['required', Rule::enum(ProjectMemberRole::class)]]);
        $person = User::query()->findOrFail($values['user_id']);
        $role = ProjectMemberRole::from($values['member_role']);
        $isNew = $project->members()->whereKey($person->id)->doesntExist();

        if ($isNew) {
            $project->members()->attach($person->id, ['member_role' => $role->value, 'joined_at' => now()]);
            if (! $person->is($this->user())) {
                $this->notifier->send($person, 'project_member', "You are now in the project {$project->name}", "Your role: {$role->label()}", '/dashboard/projects');
            }
        } else {
            $role === ProjectMemberRole::Manager || $this->keepOneManager($project, $person->id);
            $project->members()->updateExistingPivot($person->id, ['member_role' => $role->value]);
        }
        $this->log($project, $isNew ? 'member_added' : 'member_role_changed', new: ['user' => $person->name, 'role' => $role->value]);

        return ApiResponse::created(['id' => $person->id, 'name' => $person->name, 'member_role' => $role->value], 'Saved.');
    }

    /** DELETE /projects/{id}/members/{userId} */
    public function destroy(int $id, int $userId): JsonResponse
    {
        $project = $this->managed($id);
        $person = $project->members()->findOrFail($userId);
        $this->keepOneManager($project, $userId);
        $project->members()->detach($userId);
        ProjectTask::query()->where('project_id', $project->id)->where('assigned_to', $userId)->where('status', 'open')->get()->each->update(['assigned_to' => null]);
        $this->log($project, 'member_removed', new: ['user' => $person->name]);

        return ApiResponse::success(message: 'Removed from the project.');
    }

    /** GET /projects/{id}/progress */
    public function progress(int $id): JsonResponse
    {
        /** @var Project $project */
        $project = $this->find('projects', $id);
        $this->requireView('projects.view_progress');
        $results = Measurement::query()->whereHas('sample', fn (Builder $q) => $q->where('project_id', $project->id))->get(['id', 'measurement_status', 'validation_status']);
        $signedOff = $results->where('measurement_status', MeasurementStatus::Completed);
        $tasks = ProjectTask::query()->where('project_id', $project->id)->get(['id', 'status', 'due_date']);

        return ApiResponse::success([
            'sites' => $project->samplingSites()->count(), 'samples' => $project->samples()->count(),
            'samples_received' => $project->samples()->whereNotNull('received_at_lab_at')->count(),
            'results' => ['pending' => $results->count() - $signedOff->count(), 'signed_off' => $signedOff->where('validation_status', '!=', ValidationStatus::Approved)->count(), 'approved' => $signedOff->where('validation_status', ValidationStatus::Approved)->count()],
            'qaqc_open' => QAQCRecord::query()->whereNull('reviewed_at')->whereHas('sample', fn (Builder $q) => $q->where('project_id', $project->id))->count(),
            'tasks' => ['open' => $tasks->where('status', 'open')->count(), 'done' => $tasks->where('status', 'done')->count(), 'late' => $tasks->where('status', 'open')->filter(fn (ProjectTask $t) => $t->due_date?->lt(today()))->count()],
        ]);
    }

    private function managed(int $id): Project
    {
        /** @var Project $project */
        $project = $this->find('projects', $id);
        (new Workflow($this->access()))->authorize('manage_members', $project);

        return $project;
    }

    private function keepOneManager(Project $project, int $without): void
    {
        $project->members()->wherePivot('member_role', ProjectMemberRole::Manager->value)->where('users.id', '!=', $without)->exists()
            || throw ApiException::unprocessable('A project needs at least one manager. Name another one first.');
    }
}
