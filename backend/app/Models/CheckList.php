<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Containers that several people scan together: compared with what is expected, or simply collected (batch). */
class CheckList extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = ['project_id', 'kind', 'name', 'status', 'request_key', 'created_by', 'closed_at'];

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

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
