<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A manager lets an instrument be used once although its calibration is late. It stays visible. */
class CalibrationPermit extends Model
{
    use BelongsToOrganization, InLaboratory, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['laboratory_id', 'instrument_id', 'reason', 'was_due_on', 'granted_by', 'open_instrument_id', 'used_at', 'used_by', 'request_key'];

    protected function casts(): array
    {
        return ['was_due_on' => 'date', 'used_at' => UtcDateTime::class, 'created_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $row) => $row->created_at ??= now());
    }

    /** @return BelongsTo<User, $this> */
    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    protected function mutableColumns(): array
    {
        return $this->getRawOriginal('used_at') === null ? ['open_instrument_id', 'used_at', 'used_by'] : [];
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'instrument_id' => Instrument::class];
    }
}
