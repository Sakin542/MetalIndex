<?php

namespace App\Http\Resources\Organization;

use App\Support\Organizations\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Prepared by OrganizationRepository. @mixin \App\Models\Team */
class TeamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = OrganizationAccess::current($request);
        $leader = $this->leaders->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'research_focus' => $this->research_focus,
            'status' => $this->status->value,
            'department' => $this->department === null ? null : ['id' => $this->department->id, 'name' => $this->department->name],
            'leader' => $leader === null ? null : ['member_id' => $leader->id, 'name' => $leader->user->name],
            'members_count' => $this->members_count,
            // For buttons only: every request is checked again.
            'can_edit' => $access->checkEditTeam($this->resource)->allowed(),
            'can_archive' => $access->checkTeamsOf($this->department_id)->allowed(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
