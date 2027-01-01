<?php

namespace App\Models;

use App\Enums\SampleType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How samples of one type have to be kept for one metal, and for how long. Set by the
 * organization from a method it names as the source. A change makes a new version.
 */
class PreservationRule extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'series', 'version', 'is_active', 'sample_type', 'heavy_metal_id', 'containers', 'preservation_method', 'preservation_chemical',
        'max_ph', 'max_temperature', 'holding_hours', 'source', 'source_url', 'created_by',
    ];

    protected $attributes = ['version' => 1, 'is_active' => true];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_active' => 'boolean', 'sample_type' => SampleType::class, 'containers' => 'array', 'max_ph' => 'decimal:2', 'max_temperature' => 'decimal:2', 'holding_hours' => 'integer'];
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function tenantParents(): array
    {
        return ['heavy_metal_id' => HeavyMetal::class];
    }
}
