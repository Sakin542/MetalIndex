<?php

namespace App\Http\Controllers\Api\V1\Project;

use App\Enums\MilestoneStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Project\ChangeProjectStatusRequest;
use App\Http\Requests\Project\ListProjectsRequest;
use App\Http\Requests\Project\SaveProjectRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Project\MilestoneResource;
use App\Http\Resources\Project\ObjectiveResource;
use App\Http\Resources\Project\ProjectResource;
use App\Http\Resources\Project\StudyAreaResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Projects\ProjectImport;
use App\Services\Projects\ProjectPlan;
use App\Services\Projects\ProjectService;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Projects. The routes check the policy (RecordPolicy); ProjectService holds the rules. */
class ProjectController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly ProjectService $projects, private readonly ProjectPlan $plan)
    {
        parent::__construct($activity);
    }

    public function index(ListProjectsRequest $request): JsonResponse
    {
        $page = $this->rows($request)->paginate($request->perPage());

        return ApiResponse::success(ProjectResource::collection($page->getCollection())->resolve($request), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => Gate::allows('create', new Project),
        ]);
    }

    /** The same rows and filters as the list, as CSV. */
    public function export(ListProjectsRequest $request): StreamedResponse
    {
        $this->requireView('projects.export');
        $symbols = HeavyMetal::query()->pluck('symbol', 'id');
        // Read before the answer starts: the organization is only set during the request.
        $rows = $this->rows($request)->limit(10000)->get()->map(fn (Project $p) => [
            $p->project_code, $p->name, $p->status->value, $p->research_type?->value, $p->summary, $p->managers->pluck('name')->implode('; '), $p->start_date?->toDateString(), $p->end_date?->toDateString(),
            implode('; ', $p->environments ?? []), $symbols->only($p->target_metals ?? [])->implode('; '), $p->funding_source, $p->grant_number, implode('; ', $p->keywords ?? []),
        ]);
        $this->activity->log('research', 'research_exported', "Exported {$rows->count()} rows of projects");

        return Csv::download('projects-'.now()->toDateString().'.csv', ['project_code', 'name', 'status', 'research_type', 'summary', 'managers', 'start_date', 'end_date', 'environments', 'target_metals', 'funding_source', 'grant_number', 'keywords'], $rows);
    }

    public function store(SaveProjectRequest $request): JsonResponse
    {
        return ApiResponse::created($this->detail($request, $this->projects->create($request->user(), $request->values())), 'Project saved as a draft.');
    }

    public function show(Request $request, Project $project): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $project));
    }

    public function update(SaveProjectRequest $request, Project $project): JsonResponse
    {
        return $this->saved($request, $this->projects->update($request->user(), $project, $request->values(), (int) $request->validated('version'), $request->boolean('adjust_milestones'), $request->boolean('confirm_removal')), 'Project saved.');
    }

    public function status(ChangeProjectStatusRequest $request, Project $project): JsonResponse
    {
        return $this->saved($request, $this->projects->changeStatus($request->user(), $project, $request->status(), $request->validated('reason')), 'Status changed.');
    }

    public function archive(Request $request, Project $project): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->saved($request, $this->projects->archive($request->user(), $project, $reason), 'Project archived.');
    }

    public function restore(Request $request, Project $project): JsonResponse
    {
        return $this->saved($request, $this->projects->restore($request->user(), $project), 'Project restored.');
    }

    public function duplicate(Request $request, Project $project): JsonResponse
    {
        $name = $request->validate(['name' => ['nullable', 'string', 'max:255']])['name'] ?? null;

        return ApiResponse::created($this->detail($request, $this->projects->duplicate($request->user(), $project, $name)), 'Project duplicated as a new draft.');
    }

    /** Permanently, and only a draft without data. The person types the project code. */
    public function destroy(Request $request, Project $project): JsonResponse
    {
        $this->projects->delete($request->user(), $project, (string) $request->validate(['code' => ['required', 'string']])['code']);

        return ApiResponse::success(message: 'Project deleted.');
    }

    /** Projects saved in the browser. {preview: true} only checks them. */
    public function import(Request $request, ProjectImport $import): JsonResponse
    {
        Gate::authorize('create', new Project);
        $request->validate(['projects' => ['required', 'array', 'list', 'max:'.ProjectImport::MAX], 'preview' => ['sometimes', 'boolean']]);

        return ApiResponse::success($import->run($request->user(), $request->input('projects'), $request->boolean('preview')));
    }

    public function activity(Request $request, Project $project): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);

        return ApiResponse::paginated($this->history($project)->paginate(20), OrganizationActivityResource::class);
    }

    private function saved(Request $request, Project $project, string $message): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $project), $message);
    }

    /** One project with everything its overview shows. @return array<string, mixed> */
    private function detail(Request $request, Project $project): array
    {
        $this->access(fresh: true);
        $project = ProjectResource::load(Project::query())->findOrFail($project->getKey());
        $today = $this->plan->today();
        $milestones = $project->milestones()->with('owner:id,name')->get();
        $open = $milestones->filter(fn ($m) => in_array($m->status, MilestoneStatus::open(), true))->sortBy('due_date');
        $area = $project->studyArea;
        $row = (new ProjectResource($project))->resolve($request);

        return [
            ...$row,
            // The list leaves out one rare case: a closed project whose managers have all gone.
            'can' => [...$row['can'], 'name_manager' => app(RecordPolicy::class)->mayNameManager($this->access(), $project)],
            'objectives' => ObjectiveResource::collection($project->objectives()->with('owner:id,name')->get())->resolve($request),
            'study_area' => $area === null ? null : (new StudyAreaResource($area))->resolve($request),
            'next_milestones' => MilestoneResource::collection($open->take(5)->values())->resolve($request),
            'milestones_count' => [
                'total' => $milestones->count(), 'done' => $milestones->where('status', MilestoneStatus::Done)->count(),
                'overdue' => $milestones->filter->isOverdue($today)->count(),
            ],
            'recent_activity' => OrganizationActivityResource::collection($this->history($project)->limit(5)->get())->resolve($request),
            'missing' => $project->status === ProjectStatus::Active ? [] : array_values($this->plan->missing($project)),
            'has_active_manager' => $project->activeManagers()->exists(),
            'next_statuses' => array_map(fn (ProjectStatus $next) => ['status' => $next->value, 'needs_reason' => $project->status->needsReason($next)], $project->status->next()),
            'my_role' => $this->access()->roleIn($project->id)?->value,
            'today' => $today,
        ];
    }

    private function history(Project $project): Builder
    {
        return ActivityLog::query()->with('user:id,name')->where('subject_type', $project->getMorphClass())->where('subject_id', $project->getKey())->latest('id');
    }

    private function rows(ListProjectsRequest $request): Builder
    {
        $this->requireView('projects.view');
        $filters = array_filter($request->filters(), fn ($value) => $value !== null);
        $query = ProjectResource::load(Project::query()->visibleTo($this->user()))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status), fn (Builder $q) => $q->whereNot('status', ProjectStatus::Archived))
            ->when($filters['research_type'] ?? null, fn (Builder $q, $type) => $q->where('research_type', $type))
            ->when($filters['environment'] ?? null, fn (Builder $q, $environment) => $q->whereJsonContains('environments', $environment))
            ->when($filters['metal_id'] ?? null, fn (Builder $q, $metal) => $q->whereJsonContains('target_metals', (int) $metal))
            ->when($filters['manager_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('members', fn (Builder $m) => $m->where('users.id', $id)->where('project_user.member_role', ProjectMemberRole::Manager->value)))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where(fn (Builder $any) => $any->whereNull('end_date')->orWhere('end_date', '>=', $from))->whereNotNull('start_date'))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('start_date', '<=', $to))
            ->when($request->boolean('mine'), fn (Builder $q) => $q->whereHas('members', fn (Builder $m) => $m->whereKey($this->user()->getKey())))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('project_code', $like)->orWhereLike('summary', $like)
                    // JSON is compared letter by letter in MySQL.
                    ->orWhereRaw('lower(keywords) like ?', [mb_strtolower($like)]));
            });

        return $query->orderBy($filters['sort'] ?? 'id', $filters['direction'] ?? (isset($filters['sort']) ? 'asc' : 'desc'))->orderByDesc('id');
    }
}
