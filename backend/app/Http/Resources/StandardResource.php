<?php

namespace App\Http\Resources;

use App\Models\Standard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape of a standard.
 *
 * @mixin Standard
 */
class StandardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'metal_id' => $this->metal_id,
            'metal' => $this->whenLoaded('metal', fn () => [
                'id' => $this->metal->id,
                'symbol' => $this->metal->symbol,
                'name' => $this->metal->name,
            ]),
            'medium' => $this->medium->value,
            'medium_label' => $this->medium->label(),
            'reference_type' => $this->reference_type->value,
            'authority' => $this->authority,
            'value' => (float) $this->value,
            'unit' => $this->unit->value,
            'unit_label' => $this->unit->label(),
            'source' => $this->source,
            'effective_date' => $this->effective_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
