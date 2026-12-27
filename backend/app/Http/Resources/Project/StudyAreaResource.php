<?php

namespace App\Http\Resources\Project;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProjectStudyArea */
class StudyAreaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->only(['id', 'name', 'description', 'country', 'division', 'district', 'subdistrict', 'land_use', 'pollution_sources', 'boundary', 'area_km2', 'version']);
    }
}
