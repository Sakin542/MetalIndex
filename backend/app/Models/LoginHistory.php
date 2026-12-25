<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sign-in attempt. Pruned daily (model:prune) once older than
 * metalindex.auth.login_history_months.
 */
class LoginHistory extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const INVALID_CREDENTIALS = 'invalid_credentials';

    public const LOCKED_OUT = 'locked_out';

    public const UNVERIFIED = 'unverified';

    protected $fillable = ['user_id', 'email', 'successful', 'failure_reason', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return ['successful' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(config('metalindex.auth.login_history_months')));
    }
}
