<?php

namespace App\Http\Resources;

use App\Models\Standard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public JSON shape of a standard (source document) with its limits.
 *
 * @mixin Standard
 */
class StandardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'issuing_authority' => $this->issuing_authority,
            'country' => $this->country,
            'standard_type' => $this->standard_type->value,
            'standard_type_label' => $this->standard_type->label(),
            'description' => $this->description,
            'reference_document' => $this->reference_document,
            'publication_year' => $this->publication_year,
            'version' => $this->version,
            'effective_date' => $this->effective_date?->toDateString(),
            'status' => $this->status->value,
            'limits_count' => $this->whenCounted('limits'),
            'limits' => StandardLimitResource::collection($this->whenLoaded('limits')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
