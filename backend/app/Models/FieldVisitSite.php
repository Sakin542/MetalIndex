<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\FieldSiteStatus;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How far the work at one site of a visit is. */
class FieldVisitSite extends Model
{
    use HasVersion, PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'sampling_site_id', 'status', 'reason', 'changed_at', 'user_id'];

    protected function casts(): array
    {
        return ['status' => FieldSiteStatus::class, 'changed_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class, 'sampling_site_id')->withTrashed();
    }

    protected function alsoOf(): array
    {
        return ['sampling_site_id' => SamplingSite::class];
    }
}
