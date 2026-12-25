<?php

namespace App\Models;

use App\Enums\RoleRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's request for a higher role, decided by an administrator.
 */
class RoleRequest extends Model
{
    /** Written by RoleRequestService only, never from request input. */
    protected $guarded = [];

    protected $attributes = [
        'status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
    ];

    protected function casts(): array
    {
        return ['status' => RoleRequestStatus::class, 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function currentRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'current_role_id');
    }

    /** @return BelongsTo<Role, $this> */
    public function requestedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'requested_role_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
