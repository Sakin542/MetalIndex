<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\InLaboratory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one person may do in a laboratory, with which method, and until when. It ends; it never changes. */
class LaboratoryAuthorization extends Model
{
    use BelongsToOrganization, HasVersion, InLaboratory;

    protected $fillable = ['laboratory_id', 'laboratory_member_id', 'laboratory_method_id', 'instrument_id', 'sample_types', 'work', 'valid_from', 'valid_until', 'approved_by', 'evidence', 'ended_at', 'ended_by', 'end_reason', 'request_key'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['sample_types' => 'array', 'work' => 'array', 'valid_from' => 'date', 'valid_until' => 'date', 'ended_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return BelongsTo<LaboratoryMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMember::class, 'laboratory_member_id');
    }

    /** @return BelongsTo<LaboratoryMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMethod::class, 'laboratory_method_id');
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public const WORK = ['prepare', 'analyse', 'review', 'authorize'];

    /** On this day, where the laboratory is. The last day counts. */
    public function holdsOn(string $day): bool
    {
        return $this->ended_at === null && $this->valid_from->toDateString() <= $day && ($this->valid_until === null || $this->valid_until->toDateString() >= $day);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'laboratory_member_id' => LaboratoryMember::class, 'laboratory_method_id' => LaboratoryMethod::class, 'instrument_id' => Instrument::class];
    }
}
