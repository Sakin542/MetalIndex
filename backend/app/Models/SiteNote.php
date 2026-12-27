<?php

namespace App\Models;

use App\Enums\SiteNoteCategory;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A note about a sampling site. Plain text; its author edits it, a Project Manager can remove it. */
class SiteNote extends Model
{
    use BelongsToOrganization, BelongsToProject;

    protected $fillable = ['sampling_site_id', 'author_id', 'category', 'body', 'is_pinned'];

    protected $attributes = ['is_pinned' => false];

    protected function casts(): array
    {
        return ['category' => SiteNoteCategory::class, 'is_pinned' => 'boolean', 'edited_at' => 'datetime'];
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function samplingSite(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Notes about access and safety are not for viewers. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->limitRecords($query, static::projectThrough());
        $projects = $access->internalProjects();

        if ($projects !== null) {
            $query->where(fn (Builder $q) => $q->whereNotIn('category', SiteNoteCategory::INTERNAL)
                ->orWhereHas('samplingSite', fn (Builder $site) => $site->whereIn('project_id', $projects)));
        }
    }

    protected static function projectThrough(): array
    {
        return ['samplingSite'];
    }

    protected function tenantParents(): array
    {
        return ['sampling_site_id' => SamplingSite::class];
    }
}
