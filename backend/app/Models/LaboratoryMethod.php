<?php

namespace App\Models;

use App\Enums\MethodVersionState;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use App\Services\Laboratory\LaboratoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** How one laboratory works: its own form of a published method, or an in-house method. What it says is in its versions. */
class LaboratoryMethod extends Model
{
    use BelongsToOrganization;
    use InLaboratory { scopeVisibleTo as private ofSeenLaboratories; }

    protected $fillable = ['laboratory_id', 'analytical_method_id', 'kind', 'code', 'name', 'created_by', 'request_key'];

    protected $attributes = ['kind' => 'measurement'];

    /** @return BelongsTo<AnalyticalMethod, $this> */
    public function published(): BelongsTo
    {
        return $this->belongsTo(AnalyticalMethod::class, 'analytical_method_id');
    }

    /** @return HasMany<LaboratoryMethodVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(LaboratoryMethodVersion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<LaboratoryMethodVersion, $this> */
    public function approved(): HasOne
    {
        return $this->hasOne(LaboratoryMethodVersion::class)->where('state', MethodVersionState::Approved);
    }

    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $this->ofSeenLaboratories($query, $user);
        LaboratoryAccess::for($user)->limitDrafts($query, $query->qualifyColumn('laboratory_id'), fn (Builder $q) => $q->whereHas('versions', fn ($v) => $v->whereIn('state', MethodVersionState::FINISHED)));
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'analytical_method_id' => AnalyticalMethod::class];
    }
}
