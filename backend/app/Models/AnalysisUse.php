<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A container that was taken for analysis, and what is left of it. Results come in STEP 22. */
class AnalysisUse extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['project_id', 'sample_container_id', 'laboratory_id', 'open_container_id', 'taken_by', 'taken_at', 'metal_ids', 'reason', 'amount_used', 'amount_left', 'unit', 'outcome', 'ended_by', 'ended_at', 'request_key', 'instrument_id', 'laboratory_method_version_id', 'laboratory_authorization_id', 'calibration_permit_id'];

    protected function casts(): array
    {
        return ['taken_at' => UtcDateTime::class, 'ended_at' => UtcDateTime::class, 'metal_ids' => 'array', 'amount_used' => 'decimal:6', 'amount_left' => 'decimal:6'];
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** The version it was done with, also when there is a newer one. @return BelongsTo<LaboratoryMethodVersion, $this> */
    public function methodVersion(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMethodVersion::class, 'laboratory_method_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('sample_container_id'), SampleContainer::query()->withTrashed()->visibleTo($user)->select('sample_containers.id'));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_container_id' => SampleContainer::class, 'laboratory_id' => Laboratory::class, 'instrument_id' => Instrument::class, 'laboratory_method_version_id' => LaboratoryMethodVersion::class,
            'laboratory_authorization_id' => LaboratoryAuthorization::class, 'calibration_permit_id' => CalibrationPermit::class];
    }
}
