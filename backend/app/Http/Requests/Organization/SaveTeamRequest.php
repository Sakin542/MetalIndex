<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiRequest;

/** POST and PUT /api/v1/organizations/{organization}/teams. TeamService checks the leader and the department. */
class SaveTeamRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'regex:/^[^\p{C}<>]+$/u'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'research_focus' => ['sometimes', 'nullable', 'string', 'max:255'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ...($this->isMethod('post') ? ['leader_member_id' => ['required', 'integer', 'min:1']] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['leader_member_id.required' => 'Choose a leader for the team.'];
    }
}
