<?php

namespace App\Http\Controllers\Api\V1\Project;

use App\Enums\MeasurementStatus;
use App\Enums\MembershipStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\UserStatus;
use App\Enums\ValidationStatus;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Project\SaveProjectMemberRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Measurement;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\QAQCRecord;
use App\Models\User;
use App\Services\Projects\ProjectMembers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The people of a project. Names and roles only; contact details are on the members page. */
class ProjectMemberController extends ResearchController
{
    /** GET /projects/{project}/members */
    public function index(Project $project): JsonResponse
    {
        $active = OrganizationMember::query()->where('status', MembershipStatus::Active)->pluck('user_id')->flip();

        return ApiResponse::success($project->members()->orderBy('name')->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'member_role' => $u->pivot->member_role, 'responsibility' => $u->pivot->responsibility,
            'joined_at' => $u->pivot->joined_at === null ? null : substr($u->pivot->joined_at, 0, 10),
            // Suspended people keep their place but cannot open the project.
            'is_active' => $u->status === UserStatus::Active && ($active->has($u->id) || $u->isAdmin()),
        ])->all());
    }

    /** GET /projects/{project}/candidates?search=: active members of the organization who are not in the project. */
    public function candidates(Request $request, Project $project): JsonResponse
    {
        $search = (string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '');

        return ApiResponse::success(User::query()->whereIn('id', OrganizationMember::query()->where('status', MembershipStatus::Active)->select('user_id'))
            ->whereNotIn('id', $project->members()->pluck('users.id'))->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('name')->limit(50)->get(['id', 'name'])->map->only(['id', 'name'])->all());
    }

    /** POST /projects/{project}/members: adds a person, or changes one who is in it. */
    public function store(SaveProjectMemberRequest $request, Project $project, ProjectMembers $members): JsonResponse
    {
        $person = User::query()->findOrFail($request->validated('user_id'));
        $role = ProjectMemberRole::from($request->validated('member_role'));
        $members->save($request->user(), $project, $person, $role, $request->safe()->only(['responsibility', 'joined_at']));

        return ApiResponse::created(['id' => $person->id, 'name' => $person->name, 'member_role' => $role->value], 'Saved.');
    }

    /** DELETE /projects/{project}/members/{userId} */
    public function destroy(Request $request, Project $project, int $userId, ProjectMembers $members): JsonResponse
    {
        $members->remove($request->user(), $project, $userId);

        return ApiResponse::success(message: 'Removed from the project.');
    }

    /** GET /projects/{project}/progress */
    public function progress(Project $project): JsonResponse
    {
        $this->requireView('projects.view_progress');
        $results = Measurement::query()->whereHas('sample', fn (Builder $q) => $q->where('project_id', $project->id))->get(['id', 'measurement_status', 'validation_status']);
        $signedOff = $results->where('measurement_status', MeasurementStatus::Completed);
        $tasks = ProjectTask::query()->where('project_id', $project->id)->get(['id', 'status', 'due_date']);

        return ApiResponse::success([
            'sites' => $project->samplingSites()->current()->count(), 'samples' => $project->samples()->environmental()->count(),
            'samples_received' => $project->samples()->whereNotNull('received_at_lab_at')->count(),
            'results' => ['pending' => $results->count() - $signedOff->count(), 'signed_off' => $signedOff->where('validation_status', '!=', ValidationStatus::Approved)->count(), 'approved' => $signedOff->where('validation_status', ValidationStatus::Approved)->count()],
            'qaqc_open' => QAQCRecord::query()->whereNull('reviewed_at')->whereHas('sample', fn (Builder $q) => $q->where('project_id', $project->id))->count(),
            'tasks' => ['open' => $tasks->where('status', 'open')->count(), 'done' => $tasks->where('status', 'done')->count(), 'late' => $tasks->where('status', 'open')->filter(fn (ProjectTask $t) => $t->due_date?->lt(today()))->count()],
        ]);
    }
}
