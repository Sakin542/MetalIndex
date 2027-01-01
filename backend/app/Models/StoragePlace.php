<?php

namespace App\Models;

use App\Enums\StorageKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** A room, a freezer, a shelf: where containers lie, and who answers for them there. */
class StoragePlace extends Model
{
    use BelongsToOrganization, HasVersion;

    protected $fillable = ['laboratory_id', 'parent_id', 'kind', 'code', 'name', 'path', 'responsible_id', 'capacity', 'temperature_min', 'temperature_max', 'is_active'];

    protected $attributes = ['is_active' => true, 'version' => 1];

    protected function casts(): array
    {
        return ['kind' => StorageKind::class, 'capacity' => 'integer', 'temperature_min' => 'decimal:2', 'temperature_max' => 'decimal:2', 'is_active' => 'boolean', 'version' => 'integer'];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class)->withTrashed();
    }

    /** @return HasMany<SampleContainer, $this> */
    public function containers(): HasMany
    {
        return $this->hasMany(SampleContainer::class);
    }

    /** @return HasMany<TemperatureEntry, $this> */
    public function temperatures(): HasMany
    {
        return $this->hasMany(TemperatureEntry::class)->orderByDesc('measured_at')->orderByDesc('id');
    }

    /** The places of the organization, and those of the own laboratories. What lies there is limited on its own. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->seesAll() || $query->where(fn (Builder $any) => $any->whereNull($query->qualifyColumn('laboratory_id'))->orWhereIn($query->qualifyColumn('laboratory_id'), $access->laboratoryIds()));
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = Auth::user();
        $query = parent::resolveRouteBindingQuery($query, $value, $field);

        return $user instanceof User ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'parent_id' => self::class];
    }
}
