<?php

namespace App\Models;

use App\Enums\MeasurementStatus;
use App\Enums\ValidationStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One laboratory result for one metal in one sample, exactly as reported.
 *
 * Values are cast to decimal strings (never floats) so no precision is lost.
 * Once approved, the result itself can no longer be changed or deleted.
 */
class Measurement extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    protected $fillable = [
        'sample_id',
        'heavy_metal_id',
        'laboratory_id',
        'instrument_id',
        'analytical_method_id',
        'measured_value',
        'value_qualifier',
        'unit',
        'detection_limit',
        'quantification_limit',
        'measurement_uncertainty',
        'measurement_date',
        'analyst_id',
        'replicate_number',
        'measurement_status',
        'validation_status',
        'validated_by',
        'validated_at',
        'remarks',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'measurement_status' => 'completed',
        'validation_status' => 'pending',
        'metal_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'measured_value' => 'decimal:10',
            'detection_limit' => 'decimal:10',
            'quantification_limit' => 'decimal:10',
            'measurement_uncertainty' => 'decimal:10',
            'measurement_date' => 'date',
            'replicate_number' => 'integer',
            'metal_version' => 'integer',
            'measurement_status' => MeasurementStatus::class,
            'validation_status' => ValidationStatus::class,
            'validated_at' => 'datetime',
            'needs_review_since' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The result names the version of the metal it was saved and approved with. After the approval it stays.
        static::saving(function (self $result): void {
            if (! $result->exists || $result->isDirty(['heavy_metal_id', 'validation_status'])) {
                $result->metal_version = HeavyMetal::query()->whereKey($result->heavy_metal_id)->value('version') ?? 1;
            }
        });
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** @return BelongsTo<AnalyticalMethod, $this> */
    public function analyticalMethod(): BelongsTo
    {
        return $this->belongsTo(AnalyticalMethod::class);
    }

    /** @return BelongsTo<User, $this> */
    public function analyst(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analyst_id');
    }

    /** @return BelongsTo<User, $this> */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /** @return HasMany<QAQCRecord, $this> */
    public function qaqcRecords(): HasMany
    {
        return $this->hasMany(QAQCRecord::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeApproved(Builder $query): void
    {
        $query->where('validation_status', ValidationStatus::Approved);
    }

    /** After approval only remarks may still be added, and that the field record of the sample was corrected. */
    protected function mutableColumns(): array
    {
        return ['remarks', 'needs_review_since', 'needs_review_reason'];
    }

    protected function historyIsLocked(): bool
    {
        return $this->getRawOriginal('validation_status') === ValidationStatus::Approved->value;
    }

    protected function deletionIsLocked(): bool
    {
        return $this->historyIsLocked();
    }

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class, 'heavy_metal_id' => HeavyMetal::class, 'laboratory_id' => Laboratory::class, 'instrument_id' => Instrument::class, 'analytical_method_id' => AnalyticalMethod::class];
    }

    protected static function projectThrough(): array
    {
        return ['sample'];
    }
}
