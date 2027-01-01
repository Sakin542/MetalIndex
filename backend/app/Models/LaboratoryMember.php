<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\LaboratoryRole;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\InLaboratory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Somebody works in a laboratory. Without user_id the person has no account: only a name, who
 * cannot sign or approve. It ends and is never deleted, so the name stays in old records.
 */
class LaboratoryMember extends Model
{
    use BelongsToOrganization, HasVersion, InLaboratory;

    /** Only for the person and the managers. */
    public const PERSONAL = ['email', 'phone', 'qualifications'];

    protected $fillable = ['laboratory_id', 'user_id', 'open_user_id', 'added_by', 'name', 'role', 'job_title', 'starts_on', 'ends_on', 'ended_at', 'ended_by', 'end_reason', 'email', 'phone', 'qualifications'];

    protected $attributes = ['role' => 'analyst', 'version' => 1];

    protected function casts(): array
    {
        return ['role' => LaboratoryRole::class, 'starts_on' => 'date', 'ends_on' => 'date', 'ended_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $m): void {
            $m->open_user_id = $m->ended_at === null ? $m->user_id : null;
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LaboratoryAuthorization, $this> */
    public function authorizations(): HasMany
    {
        return $this->hasMany(LaboratoryAuthorization::class);
    }

    public function personName(): string
    {
        return $this->user_id === null ? (string) $this->name : $this->user->name;
    }

    /** Today, where the laboratory is. Nobody has to run a job for this to be right. */
    public function isCurrent(): bool
    {
        if ($this->ended_at !== null) {
            return false;
        }
        $today = $this->starts_on === null && $this->ends_on === null ? null : $this->laboratory->today();

        return ($this->starts_on === null || $this->starts_on->toDateString() <= $today) && ($this->ends_on === null || $this->ends_on->toDateString() >= $today);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class];
    }
}
