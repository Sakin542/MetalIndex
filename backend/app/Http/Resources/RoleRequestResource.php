<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\RoleRequest */
class RoleRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id, 'name' => $this->user?->name, 'email' => $this->user?->email,
                'email_verified' => (bool) $this->user?->hasVerifiedEmail(),
            ]),
            'current_role' => $this->currentRole?->slug,
            'current_role_label' => $this->currentRole?->name,
            'requested_role' => $this->requestedRole->slug,
            'requested_role_label' => $this->requestedRole->name,
            'reason' => $this->reason,
            'status' => $this->status->value,
            'review_note' => $this->review_note,
            'reviewed_by' => $this->reviewer?->name,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
