<?php

namespace App\Http\Resources\Site;

use App\Models\Attachment;
use App\Policies\RecordPolicy;
use App\Services\Sites\SitePhotos;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The picture itself: GET sites/{site}/photos/{photo}/image. @mixin Attachment */
class SitePhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $site = $request->route('site');
        ['update' => $update, 'delete' => $delete] = app(RecordPolicy::class)->abilities(ProjectAccess::ofRequest($request), $site);
        $open = $site->site_status->value !== 'archived';

        return [
            'id' => $this->id, 'caption' => $this->description, 'direction' => $this->direction?->value, 'taken_on' => $this->taken_on?->toDateString(), 'is_cover' => $this->is_cover,
            'name' => $this->original_name, 'size' => $this->file_size, 'uploaded_by' => $this->user?->name, 'created_at' => $this->created_at?->toIso8601String(),
            'distance_m' => $this->distance_m, 'far' => ($this->distance_m ?? 0) > SitePhotos::FAR_M,
            'can' => ['update' => $open && $update, 'delete' => $open && ($delete || ($update && $this->user_id === $request->user()->getKey()))],
        ];
    }
}
