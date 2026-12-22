<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $organization_id
 * @property string $affiliation Self-reported organization typed at registration
 * @property string|null $department
 * @property string|null $country
 * @property string|null $profile_photo_path
 * @property UserStatus $status
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Only profile data a user may set about themselves. Roles (role_user),
     * `organization_id`, `status` and `email_verified_at` are deliberately
     * absent: trusted code changes them, so a request can never grant itself
     * access or membership.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'affiliation',
        'department',
        'country',
        'profile_photo_path',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Defaults matching the database, so new models are complete before they are saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'organization_id' => null,
        'department' => null,
        'country' => null,
        'profile_photo_path' => null,
        'status' => 'active',
        'last_login_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    // ---- Relationships ------------------------------------------------------

    /** Verified organization membership (set by administrators). @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withPivot(['member_role', 'joined_at'])->withTimestamps();
    }

    /** @return HasMany<Project, $this> */
    public function managedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'project_manager_id');
    }

    /** Measurements this user performed as analyst. @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class, 'analyst_id');
    }

    /** @return HasMany<ResearchNote, $this> */
    public function researchNotes(): HasMany
    {
        return $this->hasMany(ResearchNote::class);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Database notifications, using the App\Models\Notification model.
     *
     * @return MorphMany<Notification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    // ---- Roles --------------------------------------------------------------

    /** @return Collection<int, string> Slugs of the user's roles. */
    public function roleSlugs(): Collection
    {
        return $this->loadMissing('roles')->roles->pluck('slug');
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $wanted = array_map(fn ($role) => $role instanceof UserRole ? $role->value : $role, $roles);

        return $this->roleSlugs()->intersect($wanted)->isNotEmpty();
    }

    /** The most powerful system role, used for display. */
    public function primaryRole(): ?UserRole
    {
        return $this->roleSlugs()
            ->map(fn (string $slug) => UserRole::tryFrom($slug))
            ->filter()
            ->sortBy(fn (UserRole $role) => $role->rank())
            ->first();
    }

    /** Adds a role (no-op if the user already has it). Trusted code only. */
    public function assignRole(UserRole|string $role): void
    {
        $slug = $role instanceof UserRole ? $role->value : $role;
        $roleId = Role::query()->where('slug', $slug)->value('id');

        if ($roleId === null) {
            throw new \InvalidArgumentException("Unknown role [{$slug}].");
        }

        $this->roles()->syncWithoutDetaching([$roleId]);
        $this->unsetRelation('roles');
    }

    public function hasPermission(string $slug): bool
    {
        return Permission::query()
            ->where('slug', $slug)
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('roles.id', $this->roles()->select('roles.id')))
            ->exists();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::SuperAdmin, UserRole::Admin);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** @param  Builder<self>  $query */
    public function scopeWithRole(Builder $query, UserRole|string $role): void
    {
        $slug = $role instanceof UserRole ? $role->value : $role;
        $query->whereHas('roles', fn (Builder $q) => $q->where('slug', $slug));
    }

    // ---- Notifications --------------------------------------------------------

    /** MetalIndex-branded email with a link to the React verification page. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /** MetalIndex-branded email with a link to the React reset-password page. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
