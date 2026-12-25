<?php

namespace App\Http\Requests\Organization;

use App\Enums\OrganizationRole;
use App\Http\Requests\ApiRequest;
use App\Support\CommonRules;
use Illuminate\Validation\Rule;

/** POST /api/v1/organizations/{organization}/invitations and /owner (email only) */
class InviteMemberRequest extends ApiRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', ...CommonRules::email()],
            ...($this->routeIs('api.v1.organizations.owner') ? [] : [
                // Nobody is invited as Owner: an Owner is appointed among the members.
                'role' => ['sometimes', 'nullable', 'string', Rule::in(array_column(OrganizationRole::assignable(), 'value'))],
                'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ]),
        ];
    }

    /** null: the default role from the settings. */
    public function role(): ?OrganizationRole
    {
        return OrganizationRole::tryFrom($this->validated('role') ?? '');
    }
}
