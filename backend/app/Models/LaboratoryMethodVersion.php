<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\MethodVersionState;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\InLaboratory;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Services\Laboratory\LaboratoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a laboratory method. Once approved it is locked; a change is a new version, and old work keeps this one. */
class LaboratoryMethodVersion extends Model
{
    use BelongsToOrganization, HasVersion, ProtectsScientificHistory;
    use InLaboratory { scopeVisibleTo as private ofSeenLaboratories; }

    protected $fillable = ['laboratory_id', 'laboratory_method_id', 'number', 'state', 'technique', 'sop_number', 'changes', 'metal_ids', 'sample_types', 'fractions', 'reason', 'returned_reason', 'created_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'replaced_at', 'request_key'];

    protected $attributes = ['state' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['state' => MethodVersionState::class, 'number' => 'integer', 'metal_ids' => 'array', 'sample_types' => 'array', 'fractions' => 'array', 'submitted_at' => UtcDateTime::class, 'approved_at' => UtcDateTime::class, 'replaced_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return BelongsTo<LaboratoryMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMethod::class, 'laboratory_method_id');
    }

    /** @return HasMany<MethodPerformance, $this> */
    public function performances(): HasMany
    {
        return $this->hasMany(MethodPerformance::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsToMany<Instrument, $this> */
    public function instruments(): BelongsToMany
    {
        return $this->belongsToMany(Instrument::class, 'method_version_instruments')->orderBy('instruments.name');
    }

    /** Nobody reviews a text that still moves. */
    public function isLocked(): bool
    {
        return $this->getRawOriginal('state') !== MethodVersionState::Draft->value;
    }

    protected function historyIsLocked(): bool
    {
        return $this->isLocked();
    }

    protected function mutableColumns(): array
    {
        return match ($this->getRawOriginal('state')) {
            'in_review' => ['state', 'version', 'approved_by', 'approved_at', 'returned_reason'], 'approved' => ['state', 'version', 'replaced_at'], default => [],
        };
    }

    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $this->ofSeenLaboratories($query, $user);
        LaboratoryAccess::for($user)->limitDrafts($query, $query->qualifyColumn('laboratory_id'), fn (Builder $q) => $q->whereIn($q->qualifyColumn('state'), MethodVersionState::FINISHED));
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'laboratory_method_id' => LaboratoryMethod::class];
    }
}
