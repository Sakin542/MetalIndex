<?php

namespace App\Http\Requests\Project;

use App\Enums\ProjectMemberRole;
use App\Http\Requests\ApiRequest;
use App\Support\Tenancy\TenantRule;
use Illuminate\Validation\Rule;

/** POST /projects/{project}/members. */
class SaveProjectMemberRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', TenantRule::memberUser()],
            'member_role' => ['required', Rule::enum(ProjectMemberRole::class)],
            'responsibility' => ['sometimes', 'nullable', 'string', 'max:500'],
            'joined_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return ['user_id.exists' => 'Choose an active member of this organization. Other people have to join the organization first.'];
    }
}
