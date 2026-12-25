<?php

namespace App\Models;

use App\Enums\StandardStatus;
use App\Enums\StandardType;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A published standard or reference-value set (WHO guidelines, national
 * limits, geochemical background values). Its values are StandardLimits.
 */
class Standard extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'name',
        'issuing_authority',
        'country',
        'standard_type',
        'description',
        'reference_document',
        'publication_year',
        'version',
        'effective_date',
        'status',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'standard_type' => StandardType::class,
            'status' => StandardStatus::class,
            'publication_year' => 'integer',
            'effective_date' => 'date',
        ];
    }

    /** @return HasMany<StandardLimit, $this> */
    public function limits(): HasMany
    {
        return $this->hasMany(StandardLimit::class);
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }
}
