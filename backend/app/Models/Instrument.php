<?php

namespace App\Models;

use App\Enums\InstrumentStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\InLaboratory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An analytical instrument of a laboratory.
 */
class Instrument extends Model
{
    use BelongsToOrganization, HasFactory, HasVersion, InLaboratory;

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
        'room', 'installed_on', 'responsible_id', 'no_serial_reason', 'calibration_interval_days', 'maintenance_interval_days',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'operational_status' => 'available',
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'calibration_date' => 'date',
            'next_calibration_date' => 'date',
            'maintenance_date' => 'date', 'next_maintenance_date' => 'date', 'installed_on' => 'date', 'calibration_interval_days' => 'integer', 'maintenance_interval_days' => 'integer', 'version' => 'integer',
            'operational_status' => InstrumentStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** @return HasMany<InstrumentLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(InstrumentLog::class);
    }

    /** @return HasMany<InstrumentCalibration, $this> */
    public function calibrations(): HasMany
    {
        return $this->hasMany(InstrumentCalibration::class);
    }

    /** The one on its label now. @return HasOne<TrackingCode, $this> */
    public function code(): HasOne
    {
        return $this->hasOne(TrackingCode::class, 'active_instrument_id');
    }

    /** One manager's permission to use it once although its calibration is late. @return HasOne<CalibrationPermit, $this> */
    public function openPermit(): HasOne
    {
        return $this->hasOne(CalibrationPermit::class, 'open_instrument_id');
    }

    /** From the day after the due date. Without a date nothing is late. */
    public function calibrationIsLate(string $today): bool
    {
        return $this->next_calibration_date !== null && $this->next_calibration_date->toDateString() < $today;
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
