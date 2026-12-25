<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** For the administrator's own banner. @mixin \App\Models\SupportAccess */
class SupportVisitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'organization' => [
                'id' => $this->organization->id,
                'name' => $this->organization->name,
                'code' => $this->organization->code,
                'status' => $this->organization->status->value,
                'logo_url' => $this->organization->logoUrl(),
            ],
            'reason' => $this->reason,
            'started_at' => $this->started_at->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}
