<?php

namespace App\Http\Resources\Site;

use App\Models\SiteNote;
use App\Services\Sites\SiteNotes;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The text is sent as it was written: the page shows it as text, never as HTML. @mixin SiteNote */
class SiteNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $can = SiteNotes::abilities(ProjectAccess::ofRequest($request), $this->resource);

        return [
            'id' => $this->id, 'category' => $this->category->value, 'body' => $this->body, 'is_pinned' => $this->is_pinned, 'author' => $this->author?->name,
            'created_at' => $this->created_at?->toIso8601String(), 'edited_at' => $this->edited_at?->toIso8601String(),
            'can' => $request->route('site')->site_status->value === 'archived' ? array_fill_keys(array_keys($can), false) : $can,
        ];
    }
}
