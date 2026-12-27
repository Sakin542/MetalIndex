<?php

namespace App\Http\Resources\Project;

use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProjectObjective */
class ObjectiveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'position' => $this->position, 'status' => $this->status->value,
            'owner' => $this->owner?->only(['id', 'name']), 'target_date' => $this->target_date?->toDateString(), 'success_measure' => $this->success_measure, 'version' => $this->version,
            'can' => ['report' => app(RecordPolicy::class)->reportVisible(ProjectAccess::ofRequest($request), $this->resource)->allowed()],
        ];
    }
}
