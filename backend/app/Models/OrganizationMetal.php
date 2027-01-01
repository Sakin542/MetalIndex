<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an organization chose for a metal: favourite, place in lists, units it is shown in. */
class OrganizationMetal extends Model
{
    use BelongsToOrganization, HasVersion;

    protected $fillable = ['heavy_metal_id', 'is_favourite', 'position', 'display_units'];

    protected $attributes = ['is_favourite' => false, 'position' => null, 'display_units' => null, 'version' => 1];

    protected function casts(): array
    {
        return ['is_favourite' => 'boolean', 'position' => 'integer', 'display_units' => 'array', 'version' => 'integer'];
    }

    protected function tenantParents(): array
    {
        return ['heavy_metal_id' => HeavyMetal::class];
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }
}
