<?php

namespace App\Http\Resources\Sampling;

use App\Models\SamplingPlanPoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SamplingPlanPoint */
class PointResource extends JsonResource
{
    public const WITH = ['samplingSite:id,organization_id,site_code,site_name', 'replaces:id,organization_id,label'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'label' => $this->label, 'latitude' => (float) $this->latitude, 'longitude' => (float) $this->longitude, 'stratum' => $this->stratum, 'origin' => $this->origin->value,
            'reason' => $this->reason, 'status' => $this->status->value, 'decision_reason' => $this->decision_reason, 'decided_at' => $this->decided_at?->toIso8601String(),
            'original' => $this->moved() ? ['latitude' => (float) $this->original_latitude, 'longitude' => (float) $this->original_longitude] : null,
            'is_background' => $this->is_background, 'replaces' => $this->replaces?->label, 'site' => $this->samplingSite?->only(['id', 'site_code', 'site_name']),
        ];
    }
}
