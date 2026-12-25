<?php

namespace App\Http\Requests\Access;

use App\Http\Requests\ApiRequest;
use Illuminate\Support\Carbon;

/** POST /api/v1/users/{user}/activate|suspend|deactivate|force-logout */
class ChangeUserStatusRequest extends ApiRequest
{
    public function rules(): array
    {
        $needsReason = $this->routeIs('api.v1.users.suspend', 'api.v1.users.deactivate');

        return [
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'min:3', 'max:500'],
            ...($this->routeIs('api.v1.users.suspend')
                ? ['suspended_until' => ['nullable', 'date', 'after:now', 'before:+5 years']]
                : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason. It is kept in the activity log.',
            'suspended_until.after' => 'The end date must be in the future.',
        ];
    }

    public function suspendedUntil(): ?Carbon
    {
        $until = $this->validated('suspended_until');

        return $until === null ? null : Carbon::parse($until);
    }
}
