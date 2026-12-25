<?php

namespace App\Http\Resources;

use App\Support\DeviceName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\LoginHistory */
class LoginHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toIso8601String(),
            'email' => $this->email,
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : ['id' => $this->user->id, 'name' => $this->user->name]),
            'successful' => $this->successful,
            'failure_reason' => $this->failure_reason,
            'ip_address' => $this->ip_address,
            'device' => DeviceName::from($this->user_agent),
        ];
    }
}
