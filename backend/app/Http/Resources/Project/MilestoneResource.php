<?php

namespace App\Http\Resources\Project;

use App\Policies\RecordPolicy;
use App\Services\Projects\ProjectPlan;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProjectMilestone */
class MilestoneResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'category' => $this->category->value, 'status' => $this->status->value,
            'start_date' => $this->start_date->toDateString(), 'due_date' => $this->due_date->toDateString(), 'is_overdue' => $this->isOverdue(app(ProjectPlan::class)->today()),
            'owner' => $this->owner?->only(['id', 'name']), 'version' => $this->version,
            'can' => ['report' => app(RecordPolicy::class)->reportVisible(ProjectAccess::ofRequest($request), $this->resource)->allowed()],
        ];
    }
}
