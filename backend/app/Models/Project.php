<?php

namespace App\Models;

use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Enums\ResearchType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A research project owned by an organization and led by a project manager.
 */
class Project extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, HasVersion, SoftDeletes;

    protected $fillable = [
        'project_manager_id',
        'name',
        'project_code',
        'summary',
        'description',
        'research_type',
        'environments',
        'target_metals',
        'start_date',
        'end_date',
        'funding_source',
        'grant_number',
        'keywords',
        'status',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => ProjectStatus::class,
            'status_before_archive' => ProjectStatus::class,
            'research_type' => ResearchType::class,
            'environments' => 'array',
            'target_metals' => 'array',
            'keywords' => 'array',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(ProjectMember::class)->withPivot(['member_role', 'joined_at', 'responsibility'])->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function managers(): BelongsToMany
    {
        return $this->members()->wherePivot('member_role', ProjectMemberRole::Manager->value);
    }

    /** Managers who can still sign in to the organization and work: its active members and platform administrators. @return BelongsToMany<User, $this> */
    public function activeManagers(): BelongsToMany
    {
        return $this->managers()->where('users.status', UserStatus::Active)
            ->where(fn (Builder $q) => $q->whereIn('users.id', OrganizationMember::query()->active()->select('user_id'))
                ->orWhereHas('roles', fn (Builder $role) => $role->where('slug', UserRole::Admin)));
    }

    /** @return HasMany<ProjectObjective, $this> */
    public function objectives(): HasMany
    {
        return $this->hasMany(ProjectObjective::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasOne<ProjectStudyArea, $this> */
    public function studyArea(): HasOne
    {
        return $this->hasOne(ProjectStudyArea::class);
    }

    /** @return HasMany<ProjectMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('start_date')->orderBy('due_date')->orderBy('id');
    }

    /** @return HasMany<ProjectTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /** @return HasMany<SamplingSite, $this> */
    public function samplingSites(): HasMany
    {
        return $this->hasMany(SamplingSite::class);
    }

    /** @return HasMany<Sample, $this> */
    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class);
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /** @return HasMany<Dataset, $this> */
    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class);
    }

    /** @return HasMany<Analysis, $this> */
    public function analyses(): HasMany
    {
        return $this->hasMany(Analysis::class);
    }

    /** @return HasMany<ResearchNote, $this> */
    public function researchNotes(): HasMany
    {
        return $this->hasMany(ResearchNote::class);
    }

    /** @return HasMany<Citation, $this> */
    public function citations(): HasMany
    {
        return $this->hasMany(Citation::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProjectStatus::Active);
    }

    public function projectId(): ?int
    {
        return $this->getKey();
    }

    /** Projects this person can see now. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        ProjectAccess::for($user)->limitProjects($query);
    }
}
