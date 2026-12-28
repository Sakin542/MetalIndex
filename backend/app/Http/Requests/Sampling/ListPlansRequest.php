<?php

namespace App\Http\Requests\Sampling;

use App\Enums\SamplingMethod;
use App\Enums\SamplingPlanStatus;
use App\Http\Requests\ApiListRequest;
use App\Models\Project;
use App\Models\SamplingPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Sampling plans, every version in a row of its own. Archived ones only with status=archived. */
class ListPlansRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(SamplingPlanStatus::class)],
            'method' => ['nullable', Rule::enum(SamplingMethod::class)],
        ];
    }

    /** @return Builder<SamplingPlan> */
    public function rows(): Builder
    {
        /** @var Project|null $project */
        $project = $this->route('project');
        $filters = $this->filters();

        return SamplingPlan::query()->visibleTo($this->user())
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status), fn (Builder $q) => $q->whereNot('status', SamplingPlanStatus::Archived))
            ->when($project?->id ?? $filters['project_id'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($filters['method'] ?? null, fn (Builder $q, $method) => $q->where('method', $method))
            ->when($filters['search'] ?? null, fn (Builder $q, $text) => $q->whereLike('name', '%'.addcslashes($text, '%_\\').'%'))
            ->latest('id');
    }
}
