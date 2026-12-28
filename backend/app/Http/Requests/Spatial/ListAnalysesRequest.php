<?php

namespace App\Http\Requests\Spatial;

use App\Enums\SpatialKind;
use App\Http\Requests\ApiListRequest;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Archived ones only with archived=1. */
class ListAnalysesRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::enum(SpatialKind::class)],
            'mode' => ['nullable', Rule::in(['live', 'snapshot'])],
            'archived' => ['nullable', 'boolean'],
        ];
    }

    /** @return Builder<SpatialAnalysis> */
    public function rows(): Builder
    {
        /** @var Project|null $project */
        $project = $this->route('project');
        $filters = $this->filters();

        return SpatialAnalysis::query()->visibleTo($this->user())
            ->when($filters['archived'] ?? false, fn (Builder $q) => $q->whereNotNull('archived_at'), fn (Builder $q) => $q->whereNull('archived_at'))
            ->when($project?->id ?? $filters['project_id'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($filters['kind'] ?? null, fn (Builder $q, $kind) => $q->where('kind', $kind))
            ->when($filters['mode'] ?? null, fn (Builder $q, $mode) => $q->where('mode', $mode))
            ->when($filters['search'] ?? null, fn (Builder $q, $text) => $q->whereLike('name', '%'.addcslashes($text, '%_\\').'%'))
            ->latest('id');
    }
}
