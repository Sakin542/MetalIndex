<?php

namespace App\Http\Requests\Project;

use App\Enums\MilestoneCategory;
use App\Enums\MilestoneStatus;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** POST and PUT /projects/{project}/milestones. ProjectPlan checks the owner and the dates of the project. */
class SaveMilestoneRequest extends ApiRequest
{
    public function rules(): array
    {
        $isNew = $this->isMethod('post');
        $needed = $isNew ? ['required'] : ['sometimes', 'required'];

        return [
            'title' => [...$needed, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category' => [...$needed, Rule::enum(MilestoneCategory::class)],
            'start_date' => [...$needed, 'date_format:Y-m-d'],
            'due_date' => [...$needed, 'date_format:Y-m-d'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', Rule::enum(MilestoneStatus::class)],
            ...($isNew ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
