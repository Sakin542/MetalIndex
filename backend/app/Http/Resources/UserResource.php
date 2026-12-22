<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The authenticated user's own profile. Never includes the password hash,
 * remember token or session data.
 *
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'organization' => $this->affiliation,
            'organization_id' => $this->organization_id,
            'department' => $this->department,
            'country' => $this->country,
            // Primary (most powerful) role for display, plus every assigned role.
            'role' => $this->primaryRole()?->value,
            'role_label' => $this->primaryRole()?->label(),
            'roles' => $this->roleSlugs()->values()->all(),
            'status' => $this->status->value,
            'email_verified' => $this->hasVerifiedEmail(),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
