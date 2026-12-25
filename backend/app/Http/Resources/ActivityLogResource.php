<?php

namespace App\Http\Resources;

use App\Support\DeviceName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ActivityLog */
class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            // null: the system itself, e.g. a suspension that ended.
            'user' => $this->user === null ? null : ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email],
            'module' => $this->module,
            'action' => $this->action,
            'description' => $this->description,
            'reason' => $this->reason,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'ip_address' => $this->ip_address,
            'device' => $this->user_agent === null ? null : DeviceName::from($this->user_agent),
        ];
    }
}
