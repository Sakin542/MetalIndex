<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Containers that several people scan together: compared with what is expected, or simply collected (batch). A list for a storage place has no project. */
class CheckList extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = ['project_id', 'storage_place_id', 'kind', 'name', 'status', 'request_key', 'created_by', 'closed_at'];

    protected $attributes = ['status' => 'open', 'version' => 1];

    protected function casts(): array
    {
        return ['closed_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return HasMany<CheckListItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CheckListItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<StoragePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StoragePlace::class, 'storage_place_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $any) => $any->where(fn (Builder $q) => ProjectAccess::for($user)->limitRecords($q->whereNotNull('project_id')))->orWhereIn('storage_place_id', StoragePlace::query()->visibleTo($user)->select('id')));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'storage_place_id' => StoragePlace::class];
    }
}
