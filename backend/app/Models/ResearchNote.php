<?php

namespace App\Models;

use App\Enums\ResearchNoteType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A research notebook entry (observation, hypothesis, methodology note, ...).
 */
class ResearchNote extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, SoftDeletes;

    protected $fillable = [
        'project_id',
        'user_id',
        'title',
        'content',
        'note_type',
        'is_private',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'note_type' => 'observation',
        'is_private' => false,
    ];

    protected function casts(): array
    {
        return [
            'note_type' => ResearchNoteType::class,
            'is_private' => 'boolean',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<Citation, $this> */
    public function citations(): HasMany
    {
        return $this->hasMany(Citation::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Notes of visible projects: shared ones plus the user's own private ones. A private
     * note stays private for everybody else, whatever their role.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        ProjectAccess::for($user)->limitRecords($query, static::projectThrough());
        $query->where(fn ($q) => $q->where('is_private', false)->orWhere('user_id', $user->getKey()));
    }

    /** Private notes of other people. @param  Builder<self>  $query */
    public function scopeHiddenFrom(Builder $query, User $user): void
    {
        $query->where('is_private', true)->where('user_id', '!=', $user->getKey());
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
