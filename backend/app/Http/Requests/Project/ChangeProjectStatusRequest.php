<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectStatus;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** POST /projects/{project}/status. Which change is allowed, and which one needs a reason: ProjectStatus. */
class ChangeProjectStatusRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ProjectStatus::class)->only([ProjectStatus::Active, ProjectStatus::OnHold, ProjectStatus::Completed])],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function status(): ProjectStatus
    {
        return ProjectStatus::from($this->validated('status'));
    }
}
