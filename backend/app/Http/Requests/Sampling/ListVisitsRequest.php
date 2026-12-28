<?php

namespace App\Http\Requests\Sampling;

use App\Enums\SamplingPlanStatus;
use App\Enums\VisitStatus;
use App\Http\Requests\ApiListRequest;
use App\Models\SamplingPlan;
use App\Models\SamplingVisit;
use App\Services\Projects\ProjectPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Visits of one plan, or of all plans the person sees; visits of archived plans only through their plan. */
class ListVisitsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'],
            // Visits with at least one day in this time.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in([...VisitStatus::values(), 'overdue'])],
            'mine' => ['nullable', 'boolean'],
        ];
    }

    /** @return Builder<SamplingVisit> */
    public function rows(): Builder
    {
        /** @var SamplingPlan|null $plan */
        $plan = $this->route('plan');
        $filters = $this->filters();
        $status = $filters['status'] ?? null;

        return SamplingVisit::query()->visibleTo($this->user())
            ->when($plan, fn (Builder $q) => $q->where('sampling_plan_id', $plan->id), fn (Builder $q) => $q->whereHas('plan', fn (Builder $p) => $p->whereNot('status', SamplingPlanStatus::Archived)))
            ->when($filters['project_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('plan', fn (Builder $p) => $p->where('project_id', $id)))
            ->when($filters['from'] ?? null, fn (Builder $q, $day) => $q->whereDate('end_date', '>=', $day))
            ->when($filters['to'] ?? null, fn (Builder $q, $day) => $q->whereDate('start_date', '<=', $day))
            ->when($status === 'overdue', fn (Builder $q) => $q->whereIn('status', VisitStatus::open())->whereDate('end_date', '<', app(ProjectPlan::class)->today()))
            ->when($status !== null && $status !== 'overdue', fn (Builder $q) => $q->where('status', $status))
            ->when($filters['mine'] ?? false, fn (Builder $q) => $q->whereHas('team', fn (Builder $t) => $t->where('user_id', $this->user()->getKey())))
            ->orderBy('start_date')->orderBy('id');
    }
}
