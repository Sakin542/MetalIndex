<?php

namespace App\Http\Requests\Project;

use App\Enums\ObjectiveStatus;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** POST and PUT /projects/{project}/objectives. ProjectPlan checks the owner. */
class SaveObjectiveRequest extends ApiRequest
{
    public function rules(): array
    {
        $isNew = $this->isMethod('post');

        return [
            'title' => [$isNew ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', Rule::enum(ObjectiveStatus::class)],
            'target_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'success_measure' => ['sometimes', 'nullable', 'string', 'max:500'],
            ...($isNew ? [] : ['version' => ['required', 'integer']]),
        ];
    }
}
