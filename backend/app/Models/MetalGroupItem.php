<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetalGroupItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['metal_group_id', 'heavy_metal_id', 'position'];

    protected function tenantParents(): array
    {
        return ['metal_group_id' => MetalGroup::class, 'heavy_metal_id' => HeavyMetal::class];
    }

    /** @return BelongsTo<MetalGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MetalGroup::class, 'metal_group_id');
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }
}
