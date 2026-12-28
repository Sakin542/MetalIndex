<?php

namespace App\Http\Resources;

use App\Models\MapLayer;
use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Load it with currentVersion, latestVersion, project and creator. @mixin MapLayer */
class MapLayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $latest = $this->latestVersion;
        $current = $this->currentVersion;
        // System layers are managed outside every organization, see SystemLayerController.
        $can = TenantContext::current()->id() === null || $this->isSystem() ? ['update' => false, 'delete' => false] : app(RecordPolicy::class)->abilities(ProjectAccess::ofRequest($request), $this->resource);

        return [
            ...$this->only(['id', 'code', 'name', 'kind', 'geometry_type', 'source', 'source_url', 'license', 'license_url', 'attribution', 'data_date', 'resolution', 'limitations', 'style', 'name_field', 'min_zoom', 'max_zoom', 'status', 'version']),
            'category' => $this->category->value, 'is_system' => $this->isSystem(), 'project' => $this->project?->only(['id', 'name']), 'owner' => $this->creator?->name,
            'version_id' => $this->current_version_id, 'version_number' => $current?->number, 'imported_at' => $current?->imported_at?->toIso8601String(), 'features_count' => $current?->features_count, 'bounds' => $current?->bounds, 'skipped' => (object) ($current?->skipped ?? []),
            // The newest file, when it is not the one that is shown.
            'upload' => $latest === null || $this->isSystem() ? null : [
                ...$latest->only(['number', 'status', 'progress', 'file_name', 'message', 'features_count']), 'skipped' => (object) ($latest->skipped ?? []), 'fields' => $latest->status === 'ready' ? $latest->fields : [],
            ],
            'can' => ['update' => $can['update'], 'archive' => $can['delete']],
        ];
    }

    public static function load($query)
    {
        return $query->with(['currentVersion', 'latestVersion', 'project:id,organization_id,name', 'creator:id,name']);
    }
}
