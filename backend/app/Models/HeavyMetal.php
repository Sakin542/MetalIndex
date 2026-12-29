<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A metal or metalloid that can be measured (Pb, Cd, As, ...).
 *
 * STEP 03 called this table `metals`; it was renamed, keeping every ID.
 */
class HeavyMetal extends Model
{
    use HasFactory;

    /** Beside Cr, which is total chromium. It is kept in another way and for a shorter time, so only its own rules count. */
    public const CHROMIUM_VI = 'CrVI';

    protected $table = 'heavy_metals';

    protected $fillable = [
        'name',
        'symbol',
        'atomic_number',
        'atomic_mass',
        'chemical_group',
        'description',
        'is_active',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'atomic_number' => 'integer',
            'atomic_mass' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<StandardLimit, $this> */
    public function standardLimits(): HasMany
    {
        return $this->hasMany(StandardLimit::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
