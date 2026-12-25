<?php

namespace App\Http\Resources;

use App\Models\StandardLimit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One limit of a standard. Values are decimal strings, exactly as stored,
 * so no precision is lost to floating-point conversion.
 *
 * @mixin StandardLimit
 */
class StandardLimitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'standard_id' => $this->standard_id,
            'standard' => $this->whenLoaded('standard', fn () => [
                'id' => $this->standard->id,
                'name' => $this->standard->name,
                'issuing_authority' => $this->standard->issuing_authority,
                'standard_type' => $this->standard->standard_type->value,
                'country' => $this->standard->country,
            ]),
            'heavy_metal_id' => $this->heavy_metal_id,
            'metal' => $this->whenLoaded('heavyMetal', fn () => [
                'id' => $this->heavyMetal->id,
                'symbol' => $this->heavyMetal->symbol,
                'name' => $this->heavyMetal->name,
            ]),
            'environmental_medium' => $this->environmental_medium->value,
            'environmental_medium_label' => $this->environmental_medium->label(),
            'sample_type' => $this->sample_type?->value,
            'minimum_value' => $this->minimum_value,
            'maximum_value' => $this->maximum_value,
            'limit_value' => $this->limit_value,
            'unit' => $this->unit,
            'exposure_basis' => $this->exposure_basis,
            'notes' => $this->notes,
            'source_reference' => $this->source_reference,
        ];
    }
}
