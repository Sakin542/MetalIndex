<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An analytical procedure (technique, digestion, reference standard), versioned.
 */
class AnalyticalMethod extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'name',
        'method_code',
        'technique',
        'description',
        'reference_standard',
        'digestion_method',
        'detection_range',
        'applicable_sample_types',
        'version',
        'status',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => '1.0',
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'applicable_sample_types' => 'array',
            'status' => RecordStatus::class,
        ];
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }
}
