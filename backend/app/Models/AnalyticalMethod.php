<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A published method: a reference. That it is here says nothing about a laboratory; what a
 * laboratory works by is a LaboratoryMethod. "version" is the revision of the document.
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
        'kind', 'publisher', 'published', 'fractions', 'listed_analytes', 'scope_note', 'source_name', 'source_url', 'checked_on', 'checked_by', 'checked_by_name', 'replaced_by_id',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => '1.0',
        'status' => 'active',
        'kind' => 'measurement',
        'row_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'applicable_sample_types' => 'array',
            'status' => RecordStatus::class, 'fractions' => 'array', 'checked_on' => 'date', 'row_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $method): void {
            $method->row_version = (int) $method->getRawOriginal('row_version') + 1;
        });
    }

    /** The metals its document lists. @return HasMany<MethodAnalyte, $this> */
    public function analytes(): HasMany
    {
        return $this->hasMany(MethodAnalyte::class);
    }

    /** @return BelongsTo<self, $this> */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    protected function tenantParents(): array
    {
        return ['replaced_by_id' => self::class];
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
