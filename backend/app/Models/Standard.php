<?php

namespace App\Models;

use App\Enums\ConcentrationUnit;
use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use Database\Factories\StandardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A guideline limit or background value for one metal in one medium.
 *
 * @property int $id
 * @property int $metal_id
 * @property EnvironmentalMedium $medium
 * @property ReferenceType $reference_type
 * @property string $authority
 * @property string $value
 * @property ConcentrationUnit $unit
 * @property string|null $source
 * @property Carbon|null $effective_date
 */
class Standard extends Model
{
    /** @use HasFactory<StandardFactory> */
    use HasFactory;

    protected $fillable = [
        'metal_id',
        'medium',
        'reference_type',
        'authority',
        'value',
        'unit',
        'source',
        'effective_date',
    ];

    protected function casts(): array
    {
        return [
            'metal_id' => 'integer',
            'medium' => EnvironmentalMedium::class,
            'reference_type' => ReferenceType::class,
            'unit' => ConcentrationUnit::class,
            'value' => 'decimal:6',
            'effective_date' => 'date',
        ];
    }

    /** @return BelongsTo<Metal, $this> */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(Metal::class);
    }
}
