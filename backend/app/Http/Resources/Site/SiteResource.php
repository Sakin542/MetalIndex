<?php

namespace App\Http\Resources\Site;

use App\Enums\SiteStatus;
use App\Models\SamplingSite;
use App\Models\SiteDepth;
use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A sampling site. Load it with SiteResource::load(). How to get there is not for viewers. @mixin SamplingSite */
class SiteResource extends JsonResource
{
    /** What the resource needs, so a list asks the database only once. */
    public static function load($query)
    {
        return $query->with([
            'project:id,name,project_code,status', 'creator:id,name', 'cover:id,attachable_type,attachable_id,description', 'depths',
            // Viewers do not see drafts and older versions.
            'planPoints' => fn ($q) => $q->visibleTo(request()->user())->with('plan:id,organization_id,project_id,name,version_number')->latest('id'),
        ])
            ->withCount(['samples' => fn ($q) => $q->withTrashed(), 'photos']);
    }

    public function toArray(Request $request): array
    {
        $access = ProjectAccess::ofRequest($request);
        $internal = $access->seesInternal($this->project_id);
        $number = fn (?string $value) => $value === null ? null : (float) $value;

        return [
            'id' => $this->id, 'site_code' => $this->site_code, 'field_code' => $this->field_code, 'site_name' => $this->site_name,
            'project' => $this->project->only(['id', 'name', 'project_code']),
            'site_type' => $this->site_type->value, 'type_description' => $this->type_description, 'sampling_environment' => $this->sampling_environment->value,
            'details' => (object) ($this->details ?? []), 'purpose' => $this->purpose?->value, 'site_status' => $this->site_status->value,
            'description' => $this->description, 'pollution_sources' => $this->pollution_sources, 'land_use' => $this->land_use,
            'access_directions' => $internal ? $this->access_directions : null, 'sees_internal' => $internal,
            'latitude' => (float) $this->latitude, 'longitude' => (float) $this->longitude, 'elevation' => $number($this->elevation),
            'coordinate_source' => $this->coordinate_source?->value, 'coordinate_accuracy' => $number($this->coordinate_accuracy), 'coordinates_captured_at' => $this->coordinates_captured_at?->toIso8601String(),
            ...$this->only(['country', 'division', 'district', 'subdistrict', 'union_ward', 'village', 'postal_code', 'address']),
            'depths' => $this->depths->map(fn (SiteDepth $depth) => [
                'id' => $depth->id, 'measured_from' => $depth->measured_from->value, 'min_depth' => (float) $depth->min_depth, 'max_depth' => (float) $depth->max_depth, 'unit' => $depth->unit,
                'min_depth_m' => (float) $depth->min_depth_m, 'max_depth_m' => (float) $depth->max_depth_m,
            ])->all(),
            'cover' => $this->cover === null ? null : ['id' => $this->cover->id, 'caption' => $this->cover->description],
            'plan' => ($point = $this->planPoints->first()) === null ? null : ['id' => $point->plan->id, 'name' => $point->plan->name, 'version_number' => $point->plan->version_number, 'label' => $point->label],
            'photos_count' => $this->photos_count, 'samples_count' => $this->samples_count,
            'created_by' => $this->creator?->name, 'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(), 'version' => $this->version,
            'can' => $this->abilities($access),
        ];
    }

    /** @return array<string, bool> */
    private function abilities(ProjectAccess $access): array
    {
        ['update' => $update, 'delete' => $delete] = app(RecordPolicy::class)->abilities($access, $this->resource);
        $archived = $this->site_status === SiteStatus::Archived;

        return ['update' => $update && ! $archived, 'archive' => $delete && ! $archived, 'restore' => $delete && $archived, 'delete' => $delete && $this->samples_count === 0];
    }
}
