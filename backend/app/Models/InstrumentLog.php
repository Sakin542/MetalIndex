<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\InstrumentLogKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry of the logbook of an instrument. Nobody edits it; a mistake gets a new entry that names it. */
class InstrumentLog extends Model
{
    use BelongsToOrganization, InLaboratory, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['laboratory_id', 'instrument_id', 'kind', 'happened_at', 'text', 'from_state', 'to_state', 'corrects_id', 'instrument_calibration_id', 'analysis_use_id', 'user_id', 'request_key'];

    protected function casts(): array
    {
        return ['kind' => InstrumentLogKind::class, 'happened_at' => UtcDateTime::class, 'created_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $row) => $row->created_at ??= now());
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<InstrumentCalibration, $this> */
    public function calibration(): BelongsTo
    {
        return $this->belongsTo(InstrumentCalibration::class, 'instrument_calibration_id');
    }

    /** @return BelongsTo<AnalysisUse, $this> */
    public function analysisUse(): BelongsTo
    {
        return $this->belongsTo(AnalysisUse::class);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'instrument_id' => Instrument::class, 'corrects_id' => InstrumentLog::class, 'instrument_calibration_id' => InstrumentCalibration::class, 'analysis_use_id' => AnalysisUse::class];
    }
}
