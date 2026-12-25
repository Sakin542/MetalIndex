<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** For people of the organization: without IP address, device and email. @mixin \App\Models\ActivityLog */
class OrganizationActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->user?->name,
            'action' => $this->action,
            'description' => $this->description,
            'reason' => $this->reason,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
        ];
    }
}
