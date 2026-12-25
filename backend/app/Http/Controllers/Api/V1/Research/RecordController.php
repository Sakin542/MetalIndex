<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums\MeasurementStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\SampleStatus;
use App\Enums\ValidationStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Research\Notifier;
use App\Services\Research\RecordRules;
use App\Services\Research\ReportBuilder;
use App\Support\CommonRules;
use App\Support\Csv;
use App\Support\Projects\ProjectAccess;
use App\Support\Research\Module;
use App\Support\Research\Present;
use App\Support\Research\ResearchModules;
use App\Support\Research\Workflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** List, open, create, change, archive and export of every module in ResearchModules. */
class RecordController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly Notifier $notifier, private readonly ReportBuilder $reports)
    {
        parent::__construct($activity);
    }

    public function index(Request $request, string $module): JsonResponse
    {
        $page = $this->rows($request, $module)->paginate((int) ($request->input('per_page') ?? config('metalindex.api.per_page')));
        $workflow = new Workflow($this->access());

        return ApiResponse::success($page->getCollection()->map(fn (Model $r) => Present::row($r, $workflow))->all(), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => $this->mayCreate(ResearchModules::get($module)),
        ]);
    }

    /** The same rows and filters as the list, as CSV. */
    public function export(Request $request, string $module): StreamedResponse
    {
        $this->requireView(match ($module) {
            'projects' => 'projects.export', 'reports' => 'reports.export', 'datasets' => 'datasets.download', default => null,
        });
        // Read before the answer starts: the organization is only set during the request.
        $rows = $this->rows($request, $module)->limit(10000)->get()->map(Present::flat(...));
        $columns = $rows->flatMap(array_keys(...))->unique()->values()->all();
        $this->activity->log('research', 'research_exported', "Exported {$rows->count()} rows of {$module}");

        return Csv::download("{$module}-".now()->toDateString().'.csv', $columns ?: ['id'], $rows->map(fn (array $row) => array_map(fn ($c) => $row[$c] ?? '', $columns)));
    }

    public function show(int $id, string $module): JsonResponse
    {
        $record = $this->find($module, $id);
        $this->requireView($this->viewPermission(ResearchModules::get($module)));

        return ApiResponse::success([...$this->present(ResearchModules::get($module), $record), ...$this->details($record)]);
    }

    public function store(Request $request, string $module): JsonResponse
    {
        $definition = ResearchModules::get($module);
        // Said before the form is checked. Planned sampling and tasks have a permission each: the policy decides.
        if ($module !== 'tasks' && ! $this->mayCreate($definition)) {
            throw ApiException::forbidden('Your role does not allow this.');
        }
        $values = $request->validate(($definition->rules)(null));

        /** @var Model $record */
        $record = (new $definition->model)->fill($values);
        if ($definition->author !== null) {
            $record->setAttribute($definition->author, $this->user()->getKey());
        }
        Gate::authorize('create', $record);
        if ($definition->code !== null && ($values[$definition->code[0]] ?? null) === null) {
            $record->setAttribute($definition->code[0], $definition->nextCode());
        }
        if ($record instanceof Models\Measurement) {
            $record->measurement_status = MeasurementStatus::Pending;
        }
        RecordRules::check($record);

        DB::transaction(function () use ($record) {
            $record->save();
            if ($record instanceof Models\Project) {
                $record->members()->attach($this->user()->getKey(), ['member_role' => ProjectMemberRole::Manager->value, 'joined_at' => now()]);
            }
            if ($record instanceof Models\SampleTransfer) {
                $record->sample->update(['status' => SampleStatus::InTransit]);
            }
            $this->log($record, 'created');
        });
        if ($record instanceof Models\ProjectTask) {
            $this->tellAssignee($record);
        }

        return ApiResponse::created($this->reload($module, $record), "{$definition->label} saved.");
    }

    public function update(Request $request, int $id, string $module): JsonResponse
    {
        $definition = ResearchModules::get($module);
        $record = $this->find($module, $id);
        (new Workflow($this->access()))->authorize('update', $record);

        $rules = Arr::except(($definition->rules)($record), $definition->fixed);
        $values = $request->validate(array_map(fn (array $rule) => ['sometimes', ...$rule], $rules));
        if ($definition->code !== null && ($values[$definition->code[0]] ?? null) === null) {
            unset($values[$definition->code[0]]); // an empty code keeps the one it has
        }
        $record->fill($values);
        RecordRules::check($record);

        $reason = null;
        if ($record instanceof Models\Measurement && $record->measurement_status !== MeasurementStatus::Pending) {
            $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
            $record->validation_status = ValidationStatus::Pending; // it has to be reviewed again
        }
        $new = $record->getDirty();
        $old = array_intersect_key($record->getRawOriginal(), $new);

        if ($new !== []) {
            DB::transaction(function () use ($record, $old, $new, $reason) {
                $record->save();
                $hidden = ($record->getAttributes()['is_private'] ?? false);
                $this->log($record, 'updated', $hidden ? null : $old, $hidden ? null : $new, $reason);
            });
            if ($record instanceof Models\ProjectTask && $record->wasChanged('assigned_to')) {
                $this->tellAssignee($record);
            }
        }

        return ApiResponse::success($this->reload($module, $record), "{$definition->label} saved.");
    }

    public function destroy(int $id, string $module): JsonResponse
    {
        $record = $this->find($module, $id);
        (new Workflow($this->access()))->authorize('delete', $record);

        DB::transaction(function () use ($record) {
            // Versions of an analysis are history: it is put away, not removed.
            $record instanceof Models\Analysis ? $record->update(['status' => 'archived']) : $record->delete();
            $this->log($record, 'archived');
        });

        return ApiResponse::success(message: ResearchModules::get($module)->label.' archived.');
    }

    private function rows(Request $request, string $name): Builder
    {
        $module = ResearchModules::get($name);
        $this->requireView($this->viewPermission($module));
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'page' => ['integer', 'min:1'], 'per_page' => CommonRules::perPage(),
            'project_id' => ['nullable', 'integer'], 'mine' => ['nullable', 'boolean'],
            ...array_fill_keys(array_diff($module->filters, ['project_id']), ['nullable', 'string', 'max:50']),
        ]);
        $query = $module->query($this->access())->with($module->with);

        if (($filters['project_id'] ?? null) !== null && $module->inProject()) {
            $this->inProject($query, (int) $filters['project_id']);
        }
        foreach (array_diff($module->filters, ['project_id']) as $column) {
            if (($filters[$column] ?? '') !== '') {
                $query->where($column, $filters[$column]);
            }
        }
        if ($name === 'tasks' && ($filters['mine'] ?? false)) {
            $query->where('assigned_to', $this->user()->getKey());
        }
        if ($name === 'analyses' && ($filters['status'] ?? null) === null) {
            $query->where('status', '!=', 'archived');
        }
        if (($filters['search'] ?? '') !== '') {
            $like = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(function (Builder $any) use ($module, $like) {
                foreach ($module->search as $column) {
                    str_contains($column, '.')
                        ? $any->orWhereHas(strtok($column, '.'), fn (Builder $q) => $q->whereLike(substr($column, strpos($column, '.') + 1), $like))
                        : $any->orWhereLike($any->qualifyColumn($column), $like);
                }
            });
        }

        return $query->latest('id');
    }

    private function inProject(Builder $query, int $projectId): void
    {
        $model = $query->getModel();
        match (true) {
            $model instanceof Models\Project => $query->whereKey($projectId),
            $model->projectPath() === [] => $query->where($query->qualifyColumn('project_id'), $projectId),
            default => $query->whereHas($model->projectPath()[0], fn (Builder $q) => $this->inProject($q, $projectId)),
        };
    }

    private function viewPermission(Module $module): ?string
    {
        return $module->inProject() ? RecordPolicy::PERMISSIONS[$module->model][0] : 'laboratories.view';
    }

    private function mayCreate(Module $module): bool
    {
        if (! $this->access()->organization->allowUnlessReadOnly()->allowed()) {
            return false;
        }
        if ($module->model === Models\ProjectTask::class) {
            return $this->access()->may('tasks.assign') || $this->access()->may('sampling_plans.manage');
        }

        return $this->access()->may($module->inProject() ? RecordPolicy::PERMISSIONS[$module->model][1] : 'laboratories.manage');
    }

    /** Only when one record is opened. @return array<string, mixed> */
    private function details(Model $record): array
    {
        return match (true) {
            $record instanceof Models\Report => ['content' => $this->reports->content($record)],
            $record instanceof Models\Dataset => ['versions' => $record->versions()->with('creator:id,name')->get()->map(fn ($v) => Present::row($v))->all()],
            $record instanceof Models\Analysis => AnalysisController::versions($record),
            $record instanceof Models\Sample => ['transfers' => $record->transfers()->with(['sender:id,name', 'receiver:id,name'])->latest('id')->get()->map(fn ($t) => Present::row($t))->all()],
            default => [],
        };
    }

    private function tellAssignee(Models\ProjectTask $task): void
    {
        $person = $task->assignee()->first();
        if ($person !== null && ! $person->is($this->user())) {
            $this->notifier->send($person, 'task_assigned', 'New task', $task->title.($task->due_date === null ? '' : ' (until '.$task->due_date->toDateString().')'), '/dashboard/tasks');
        }
    }
}
