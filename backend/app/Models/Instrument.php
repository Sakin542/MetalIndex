<?php

namespace App\Models;

use App\Enums\InstrumentStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An analytical instrument of a laboratory.
 */
class Instrument extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'laboratory_id',
        'name',
        'instrument_code',
        'instrument_type',
        'manufacturer',
        'model',
        'serial_number',
        'calibration_date',
        'next_calibration_date',
        'operational_status',
        'remarks',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'operational_status' => 'operational',
    ];

    protected function casts(): array
    {
        return [
            'calibration_date' => 'date',
            'next_calibration_date' => 'date',
            'operational_status' => InstrumentStatus::class,
        ];
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class];
    }
}
