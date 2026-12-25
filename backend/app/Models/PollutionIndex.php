<?php

namespace App\Models;

use App\Enums\EnvironmentalMedium;
use App\Enums\PollutionIndexCategory;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Definition of a pollution index and its methodology version. Calculation
 * code lives in the analysis services, not here.
 */
class PollutionIndex extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $table = 'pollution_indices';

    protected $fillable = [
        'name',
        'code',
        'category',
        'description',
        'formula_description',
        'methodology_reference',
        'applicable_medium',
        'version',
        'is_active',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => '1.0',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'category' => PollutionIndexCategory::class,
            'applicable_medium' => EnvironmentalMedium::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<IndexResult, $this> */
    public function indexResults(): HasMany
    {
        return $this->hasMany(IndexResult::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }
}
