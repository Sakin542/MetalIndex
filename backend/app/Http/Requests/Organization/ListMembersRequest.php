<?php

namespace App\Http\Requests\Organization;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationRole;
use App\Http\Requests\ApiListRequest;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\Rule;

/** GET /api/v1/organizations/{organization}/members?search=&role=&department=&team=&status= */
class ListMembersRequest extends ApiListRequest
{
    /** Suspended and former members are shown to those who manage members only. */
    public function authorize(): bool
    {
        $status = $this->query('status');

        if (in_array($status, [null, '', MembershipStatus::Active->value], true) || OrganizationAccess::current($this)->seesMemberDetails()) {
            return true;
        }

        throw new AuthorizationException('Only an Owner or Organization Admin can see suspended and former members.');
    }

    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', 'nullable', Rule::enum(OrganizationRole::class)],
            'department' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'team' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => ['sometimes', 'nullable', Rule::enum(MembershipStatus::class)],
        ];
    }
}
