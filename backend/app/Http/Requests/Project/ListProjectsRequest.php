<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectEnvironment;
use App\Enums\ProjectStatus;
use App\Enums\ResearchType;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /projects and /projects/export. Archived projects are left out unless status=archived. */
class ListProjectsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
            'research_type' => ['nullable', Rule::enum(ResearchType::class)],
            'environment' => ['nullable', Rule::enum(ProjectEnvironment::class)],
            'metal_id' => ['nullable', 'integer'],
            'manager_id' => ['nullable', 'integer'],
            // Projects that run at some time between these days.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'mine' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['name', 'project_code', 'status', 'start_date', 'end_date', 'created_at', 'updated_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
