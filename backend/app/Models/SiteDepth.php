<?php

namespace App\Models;

use App\Enums\DepthReference;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A planned sampling depth of a site: as it was typed, and in metres. The depth of a real sample is in samples. */
class SiteDepth extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['sampling_site_id', 'measured_from', 'min_depth', 'max_depth', 'unit', 'min_depth_m', 'max_depth_m'];

    protected function casts(): array
    {
        return ['measured_from' => DepthReference::class, 'min_depth' => 'decimal:2', 'max_depth' => 'decimal:2', 'min_depth_m' => 'decimal:4', 'max_depth_m' => 'decimal:4'];
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function samplingSite(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class);
    }

    protected static function projectThrough(): array
    {
        return ['samplingSite'];
    }

    protected function tenantParents(): array
    {
        return ['sampling_site_id' => SamplingSite::class];
    }
}
