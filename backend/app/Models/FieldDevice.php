<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The browser of a phone that somebody uses for field work. It belongs to a person, not to a project. */
class FieldDevice extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['uuid', 'user_id', 'name', 'session_hash', 'clock_offset_s', 'last_sync_at'];

    protected $hidden = ['session_hash'];

    protected function casts(): array
    {
        return ['last_sync_at' => UtcDateTime::class, 'blocked_at' => UtcDateTime::class, 'clock_offset_s' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<FieldSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(FieldSession::class);
    }
}
