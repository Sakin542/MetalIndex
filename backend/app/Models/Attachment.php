<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\AttachmentCategory;
use App\Enums\FieldPhotoCategory;
use App\Enums\PhotoDirection;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Metadata of a file stored on a Laravel Storage disk. File contents are
 * never stored in MySQL. Can be attached to any record (polymorphic).
 */
class Attachment extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory;

    protected $fillable = [
        'user_id',
        'project_id',
        'file_name',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'file_category',
        'attachable_type',
        'attachable_id',
        'description',
        'thumbnail_path',
        'direction',
        'taken_on',
        'is_cover',
        'distance_m',
        'field_uuid', 'sampling_visit_id', 'field_category', 'photo_source', 'captured_at', 'latitude', 'longitude', 'gps_accuracy', 'original_sha256', 'purpose', 'scan_state',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $file) => $file->project_id ??= $file->attachableProjectId());
    }

    /** A file follows the project of its record. */
    private function attachableProjectId(): ?int
    {
        $record = $this->attachable()->getResults();

        return $record !== null && method_exists($record, 'projectId') ? $record->projectId() : null;
    }

    /**
     * Files of visible projects, without those of somebody else's private note. A file that
     * belongs to no project is for whoever sees everything, and for the person who uploaded it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);

        $query
            // Files of a laboratory have rules of their own: LaboratoryFiles.
            ->whereNull('purpose')
            // limitRecords() adds nothing for them, and the "or" below would then be the only condition.
            ->when(! $access->seesAll(), fn (Builder $q) => $q->where(fn (Builder $any) => $any
                ->where(fn (Builder $in) => $access->limitRecords($in))
                ->orWhere(fn (Builder $own) => $own->whereNull('project_id')->where('user_id', $user->getKey()))))
            // NULL-safe: most files are not attached to a note.
            ->where(fn (Builder $q) => $q->whereNull('attachable_type')->orWhere('attachable_type', '!=', 'research_note')
                ->orWhereNotIn('attachable_id', ResearchNote::query()->withTrashed()->hiddenFrom($user)->select('id')));
    }

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'file_category' => AttachmentCategory::class,
            'direction' => PhotoDirection::class,
            'taken_on' => 'date',
            'is_cover' => 'boolean',
            'distance_m' => 'integer',
            'field_category' => FieldPhotoCategory::class,
            'captured_at' => UtcDateTime::class,
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'gps_accuracy' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** The field work it was taken during. @return BelongsTo<SamplingVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SamplingVisit::class, 'sampling_visit_id');
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Photos of a sampling site: cleaned copies with a thumbnail (SitePhotos). */
    public function isSitePhoto(): bool
    {
        return $this->thumbnail_path !== null;
    }

    /** Files can only be attached to records of the organization. */
    protected function tenantParents(): array
    {
        $type = $this->getAttributes()['attachable_type'] ?? null;
        $model = $type === null ? null : Relation::getMorphedModel($type);
        $isTenantModel = $model !== null && in_array(BelongsToOrganization::class, class_uses_recursive($model), true);

        return ['project_id' => Project::class, 'attachable_id' => $isTenantModel ? $model : null, 'sampling_visit_id' => SamplingVisit::class];
    }
}
