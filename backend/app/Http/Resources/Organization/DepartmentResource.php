<?php

namespace App\Http\Resources\Organization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Prepared by OrganizationRepository. @mixin \App\Models\Department */
class DepartmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $head = $this->getRelation('headMember');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'status' => $this->status->value,
            'head' => $head === null ? null : ['member_id' => $head->id, 'name' => $head->user->name],
            'members_count' => $this->members_count,
            'teams_count' => $this->teams_count,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
