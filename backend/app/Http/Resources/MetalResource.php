<?php

namespace App\Http\Resources;

use App\Models\HeavyMetal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape of a heavy metal.
 *
 * @mixin HeavyMetal
 */
class MetalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'symbol' => $this->symbol,
            'name' => $this->name,
            'atomic_number' => $this->atomic_number,
            'atomic_mass' => $this->atomic_mass,
            'chemical_group' => $this->chemical_group,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'standard_limits_count' => $this->whenCounted('standardLimits'),
            'standard_limits' => StandardLimitResource::collection($this->whenLoaded('standardLimits')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
