<?php

namespace App\Models;

use App\Enums\EnvironmentalMedium;
use App\Enums\SampleType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One limit or reference value of a standard, for one metal, medium and unit.
 */
class StandardLimit extends Model
{
    use HasFactory;

    protected $fillable = [
        'standard_id',
        'heavy_metal_id',
        'sample_type',
        'environmental_medium',
        'minimum_value',
        'maximum_value',
        'limit_value',
        'unit',
        'exposure_basis',
        'notes',
        'source_reference',
    ];

    protected function casts(): array
    {
        return [
            'sample_type' => SampleType::class,
            'environmental_medium' => EnvironmentalMedium::class,
            'minimum_value' => 'decimal:10',
            'maximum_value' => 'decimal:10',
            'limit_value' => 'decimal:10',
        ];
    }

    /** @return BelongsTo<Standard, $this> */
    public function standard(): BelongsTo
    {
        return $this->belongsTo(Standard::class);
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }
}
