<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Database\Factories\UserFactory;
use App\Support\Organizations\SettingsCatalogue;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $organization_id Organization last worked in. Gives no access: that is organization_members
 * @property string $affiliation Self-reported organization typed at registration
 * @property string|null $pending_email New address waiting for verification
 * @property string|null $department
 * @property string|null $research_field
 * @property string|null $orcid
 * @property string|null $country
 * @property string|null $profile_photo_path
 * @property UserStatus $status
 * @property string|null $status_reason
 * @property \Illuminate\Support\Carbon|null $suspended_until
 * @property \Illuminate\Support\Carbon|null $status_changed_at
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Only profile data a user may set about themselves. Roles (role_user),
     * `organization_id`, `status`, `pending_email`, `profile_photo_path` and
     * `email_verified_at` are deliberately absent: trusted code changes them, so
     * a request can never grant itself access or membership.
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
        'research_field',
        'orcid',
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
        'pending_email' => null,
        'department' => null,
        'research_field' => null,
        'orcid' => null,
        'country' => null,
        'profile_photo_path' => null,
        'status' => 'active',
        'status_reason' => null,
        'suspended_until' => null,
        'status_changed_at' => null,
        'status_changed_by' => null,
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
            'suspended_until' => 'datetime',
            'status_changed_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    // ---- Relationships ------------------------------------------------------

    /** Memberships of every status. @return HasMany<OrganizationMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** The organization last worked in; a preference, not proof of membership. @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /** The administrator who last changed the status. @return BelongsTo<User, $this> */
    public function statusChanger(): BelongsTo
    {
        return $this->belongsTo(self::class, 'status_changed_by');
    }

    /** Own display choices; empty ones follow the organization. @return HasOne<UserPreference, $this> */
    public function preferences(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    /** What this person chose; NULL where the organization decides. @return array<string, string|null> */
    public function ownPreferences(): array
    {
        $own = $this->preferences()->first()?->only(SettingsCatalogue::PREFERENCES) ?? [];

        return [...array_fill_keys(SettingsCatalogue::PREFERENCES, null), ...$own];
    }

    /** @return HasMany<LoginHistory, $this> */
    public function loginHistory(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->using(ProjectMember::class)->withPivot(['member_role', 'joined_at'])->withTimestamps();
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

    /** Gives the user this platform role and no other. Trusted code only. */
    public function setRole(UserRole $role): void
    {
        $this->roles()->sync([Role::query()->where('slug', $role->value)->valueOrFail('id')]);
        $this->unsetRelation('roles');
    }

    /**
     * The single place where permissions are decided (Gate, middleware and
     * policies all end here). Read from the database every time, never cached,
     * so a change applies to the user's next request.
     */
    public function hasPermission(string $slug): bool
    {
        return Permission::query()
            ->where('slug', $slug)
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('roles.id', $this->roles()->select('roles.id')))
            ->exists();
    }

    /** @return Collection<int, string> Names of everything the user may do. */
    public function permissionSlugs(): Collection
    {
        return Permission::query()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('roles.id', $this->roles()->select('roles.id')))
            ->orderBy('slug')
            ->pluck('slug');
    }

    /** Only for the Admin protection rules. Everything else checks a permission. */
    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    /** Path of the photo below the API base URL. It changes with every upload, so caches never show an old one. */
    public function photoUrl(): ?string
    {
        return $this->profile_photo_path === null
            ? null
            : "/users/{$this->id}/photo?v=".substr(sha1($this->profile_photo_path), 0, 8);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Suspended or deactivated: may not sign in or use a session. */
    public function isBlocked(): bool
    {
        return in_array($this->status, [UserStatus::Suspended, UserStatus::Deactivated], true);
    }

    public function suspensionHasEnded(): bool
    {
        return $this->status === UserStatus::Suspended && $this->suspended_until?->isPast() === true;
    }

    /** What a blocked user is told, only ever after a correct password or with a valid session. */
    public function blockedMessage(): string
    {
        return match (true) {
            $this->status === UserStatus::Deactivated => 'This account has been deactivated. Please contact your MetalIndex administrator.',
            $this->suspended_until !== null => 'This account is suspended until '.$this->suspended_until->format('j F Y, H:i T').'. Please contact your MetalIndex administrator.',
            default => 'This account has been suspended. Please contact your MetalIndex administrator.',
        };
    }

    /** A verified address turns a pending registration into an active account. */
    public function markEmailAsVerified(): bool
    {
        return $this->forceFill([
            'email_verified_at' => $this->freshTimestamp(),
            'status' => $this->status === UserStatus::Pending ? UserStatus::Active : $this->status,
        ])->save();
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
