<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectEnvironment;
use App\Enums\ResearchType;
use App\Http\Requests\ApiRequest;
use App\Models\Project;
use App\Rules\MetalChoice;
use App\Support\Tenancy\TenantRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * POST /projects: a draft, of which only the title is required.
 * PUT /projects/{project}: any part of the details, with the version the form was opened with.
 */
class SaveProjectRequest extends ApiRequest
{
    /** Said before the form is checked. A change is checked by the route. */
    public function authorize(): bool
    {
        $this->route('project') === null && Gate::authorize('create', new Project);

        return true;
    }

    public function rules(): array
    {
        $project = $this->route('project');

        return [
            'name' => [$project === null ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'project_code' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[\pL\pN._\/-]+$/u', TenantRule::unique(Project::class, 'project_code')->ignore($project)],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'research_type' => ['sometimes', 'nullable', Rule::enum(ResearchType::class)],
            'environments' => ['sometimes', 'nullable', 'array', 'list', 'max:4'],
            'environments.*' => ['distinct', Rule::enum(ProjectEnvironment::class)],
            'target_metals' => ['sometimes', 'nullable', 'array', 'list', 'max:50', MetalChoice::active($project->target_metals ?? [])],
            'target_metals.*' => ['integer', 'distinct'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'], // compared with the start date in ProjectService, which knows both
            'funding_source' => ['sometimes', 'nullable', 'string', 'max:255'],
            'grant_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'keywords' => ['sometimes', 'nullable', 'array', 'list', 'max:20'],
            'keywords.*' => ['string', 'max:50', 'distinct:ignore_case'],
            ...($project === null ? [] : ['version' => ['required', 'integer'], 'adjust_milestones' => ['sometimes', 'boolean'], 'confirm_removal' => ['sometimes', 'boolean']]),
        ];
    }

    /** What belongs to the project itself. @return array<string, mixed> */
    public function values(): array
    {
        $values = $this->safe()->except(['version', 'adjust_milestones', 'confirm_removal']);
        // Numbers, however they were sent: the filter by metal compares them.
        if (is_array($values['target_metals'] ?? null)) {
            $values['target_metals'] = array_map(intval(...), $values['target_metals']);
        }

        return $values;
    }
}
