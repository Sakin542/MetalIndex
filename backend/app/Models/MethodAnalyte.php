<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A metal that the document of a published method lists. */
class MethodAnalyte extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['analytical_method_id', 'heavy_metal_id', 'note'];

    /** @return BelongsTo<HeavyMetal, $this> */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class, 'heavy_metal_id');
    }

    /** @return BelongsTo<AnalyticalMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(AnalyticalMethod::class, 'analytical_method_id');
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    protected function tenantParents(): array
    {
        return ['analytical_method_id' => AnalyticalMethod::class, 'heavy_metal_id' => HeavyMetal::class];
    }
}
