<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * University, institute, agency or laboratory operator.
 */
class Organization extends Model
{
    use HasFactory, SoftDeletes;

    /** `status` and `logo_path` are set by OrganizationService only. */
    protected $fillable = [
        'name',
        'code',
        'slug',
        'organization_type',
        'registration_number',
        'email',
        'phone',
        'address',
        'city',
        'country',
        'website',
        'description',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'logo_path' => null,
    ];

    protected function casts(): array
    {
        return [
            'organization_type' => OrganizationType::class,
            'status' => OrganizationStatus::class,
        ];
    }

    protected static function booted(): void
    {
        // Both are unique and required; callers that only know the name get usable ones.
        static::creating(function (self $organization) {
            $organization->code ??= 'ORG-'.Str::upper(Str::random(8));
            $organization->slug ??= Str::limit(Str::slug($organization->name), 90, '').'-'.Str::lower($organization->code);
        });
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** With and without access right now, but not the people who left. @return HasMany<OrganizationMember, $this> */
    public function currentMembers(): HasMany
    {
        return $this->members()->whereIn('status', MembershipStatus::current());
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function activeOwners(): HasMany
    {
        return $this->members()->activeOwners();
    }

    /** @return HasMany<Department, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /** @return HasMany<Team, $this> */
    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** @return HasMany<OrganizationSetting, $this> */
    public function settings(): HasMany
    {
        return $this->hasMany(OrganizationSetting::class);
    }

    /** @return HasMany<UserInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    /** Below the API base URL. Changes with every upload, so caches never show an old one. */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : "/organizations/{$this->id}/logo?v=".substr(sha1($this->logo_path), 0, 8);
    }

    /** Users who last worked in this organization. Membership is members(). @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<Laboratory, $this> */
    public function laboratories(): HasMany
    {
        return $this->hasMany(Laboratory::class);
    }

    /** @return HasMany<ActivityLog, $this> */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
