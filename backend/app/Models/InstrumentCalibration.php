<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A calibration or maintenance that was done. It never changes; a correction goes into the logbook. */
class InstrumentCalibration extends Model
{
    use BelongsToOrganization, InLaboratory, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['laboratory_id', 'instrument_id', 'kind', 'done_on', 'done_by', 'result', 'certificate_number', 'next_due_on', 'note', 'user_id', 'request_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date', 'next_due_on' => 'date', 'created_at' => UtcDateTime::class];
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

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'instrument_id' => Instrument::class];
    }
}
