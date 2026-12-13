<?php

namespace App\Http\Resources;

use App\Models\Metal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape of a metal.
 *
 * @mixin Metal
 */
class MetalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'symbol' => $this->symbol,
            'name' => $this->name,
            'atomic_number' => $this->atomic_number,
            'atomic_weight' => $this->atomic_weight !== null ? (float) $this->atomic_weight : null,
            'standards_count' => $this->whenCounted('standards'),
            'standards' => StandardResource::collection($this->whenLoaded('standards')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
