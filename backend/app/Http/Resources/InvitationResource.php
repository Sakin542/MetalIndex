<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Never contains the link or its token: nobody can read them back. @mixin \App\Models\UserInvitation */
class InvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            // For an organization: the role there.
            'role' => $this->organization_role?->value ?? $this->role->slug,
            'role_label' => $this->organization_role?->label() ?? $this->role->name,
            'department' => $this->whenLoaded('department', fn () => $this->department?->name),
            'status' => $this->status(),
            // An expired invitation can be resent unless a newer one took its place.
            'can_resend' => $this->open_email !== null,
            'invited_by' => $this->inviter?->name,
            'last_sent_at' => $this->last_sent_at?->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
