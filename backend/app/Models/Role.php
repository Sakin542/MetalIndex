<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A platform role (Super Admin, Researcher, ...). Users get roles through role_user.
 */
class Role extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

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

    public static function findBySlug(UserRole|string $slug): ?self
    {
        return static::query()->where('slug', $slug instanceof UserRole ? $slug->value : $slug)->first();
    }
}
