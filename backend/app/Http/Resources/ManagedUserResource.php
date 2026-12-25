<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * A user as administrators see them in user management.
 *
 * @mixin \App\Models\User
 */
class ManagedUserResource extends JsonResource
{
    /** ability => what the signed-in user may do to this one; for buttons only. */
    private const ABILITIES = ['update', 'assignRole', 'activate', 'suspend', 'deactivate', 'forceLogout', 'sendPasswordReset'];

    private bool $detailed = false;

    public static function detailed(mixed $user): self
    {
        $resource = new self($user->loadMissing(['roles', 'statusChanger']));
        $resource->detailed = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        $role = $this->primaryRole();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'photo_url' => $this->photoUrl(),
            'organization' => $this->affiliation,
            'department' => $this->department,
            'country' => $this->country,
            'research_field' => $this->research_field,
            'orcid' => $this->orcid,
            'role' => $role?->value,
            'role_label' => $role?->label(),
            'status' => $this->status->value,
            'suspended_until' => $this->suspended_until?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            ...($this->detailed ? [
                'pending_email' => $this->pending_email,
                'status_reason' => $this->status_reason,
                'status_changed_at' => $this->status_changed_at?->toIso8601String(),
                'status_changed_by' => $this->statusChanger?->name,
                'abilities' => collect(self::ABILITIES)
                    ->mapWithKeys(fn (string $ability) => [$ability => Gate::allows($ability, $this->resource)])
                    ->all(),
            ] : []),
        ];
    }
}
