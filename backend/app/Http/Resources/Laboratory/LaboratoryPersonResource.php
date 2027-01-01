<?php

namespace App\Http\Resources\Laboratory;

use App\Models\LaboratoryMember;
use App\Services\Laboratory\LaboratoryAccess;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Contact details and qualifications are only for the person and the managers. Load user and laboratory. @mixin LaboratoryMember */
class LaboratoryPersonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = LaboratoryAccess::of(ProjectAccess::ofRequest($request));
        $own = $this->open_user_id === $request->user()->getKey();

        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'name' => $this->personName(), 'login' => $this->user_id !== null, 'role' => $this->role->value, 'role_label' => $this->role->label(), 'job_title' => $this->job_title,
            'starts_on' => $this->starts_on?->toDateString(), 'ends_on' => $this->ends_on?->toDateString(), 'current' => $this->isCurrent(), 'ended_at' => $this->ended_at?->toIso8601String(), 'end_reason' => $this->end_reason, 'version' => $this->version,
            ...($own || $access->manages($this->laboratory_id) ? $this->only(LaboratoryMember::PERSONAL) : []), 'private' => $own || $access->manages($this->laboratory_id),
            'can' => ['update' => $this->ended_at === null && $access->manages($this->laboratory_id) && ($this->role->value !== 'manager' || $access->runs())],
        ];
    }
}
