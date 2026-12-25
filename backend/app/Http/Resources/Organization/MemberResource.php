<?php

namespace App\Http\Resources\Organization;

use App\Enums\OrganizationPermission as Permission;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Email address and dates only for those who manage members. @mixin \App\Models\OrganizationMember */
class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = OrganizationAccess::current($request);

        return [
            'id' => $this->id,
            'name' => $this->user->name,
            'is_me' => $this->user_id === $access->user->id,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'status' => $this->status->value,
            'department' => $this->department === null ? null : ['id' => $this->department->id, 'name' => $this->department->name],
            'team_role' => $this->whenPivotLoaded('team_members', fn () => $this->pivot->role),
            $this->mergeWhen($access->seesMemberDetails(), fn () => [
                'email' => $this->user->email,
                'joined_at' => $this->joined_at?->toIso8601String(),
                'ended_at' => $this->ended_at?->toIso8601String(),
            ]),
            'teams' => $this->whenLoaded('teams', fn () => $this->teams->map(fn ($team) => [
                'id' => $team->id, 'name' => $team->name, 'status' => $team->status->value, 'role' => $team->pivot->role,
            ])->all()),
            // For buttons only: every request is checked again.
            'can_update' => $this->status->isCurrent() && $access->checkMember(Permission::UpdateMembers, $this->resource)->allowed(),
            'can_remove' => $this->status->isCurrent() && $access->checkMember(Permission::RemoveMembers, $this->resource)->allowed(),
        ];
    }
}
