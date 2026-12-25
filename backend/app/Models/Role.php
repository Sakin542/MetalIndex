<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A platform role (Admin, Researcher, ...). Users get roles through role_user.
 */
class Role extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'permissions_initialized_at' => 'datetime'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    /** The matching system role, or null for a custom role. */
    public function systemRole(): ?UserRole
    {
        return UserRole::tryFrom($this->slug);
    }

    /**
     * Makes changes to administrators wait for each other. Must be the first
     * query of a transaction: MySQL fixes what a transaction sees at its first
     * plain read, which then happens after the previous change was committed.
     */
    public static function lockAdminChanges(): void
    {
        static::query()->where('slug', UserRole::Admin->value)->lockForUpdate()->first();
    }

    public static function findBySlug(UserRole|string $slug): ?self
    {
        return static::query()->where('slug', $slug instanceof UserRole ? $slug->value : $slug)->first();
    }
}
