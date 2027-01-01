<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\DepthReference;
use App\Enums\ProjectMemberRole;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical environmental sample: planned, or collected at a sampling site.
 *
 * collection_date and collection_time are the clock at the place, collected_at is the same
 * moment in UTC. sample_depth and depth_bottom are as they were typed, in depth_unit;
 * depth_top_m and depth_bottom_m are metres. sample_description holds the personal notes.
 */
class Sample extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, HasVersion, SoftDeletes;

    protected $fillable = [
        'project_id', 'sampling_site_id', 'sample_code', 'sample_type', 'collection_date', 'collection_time', 'collected_by', 'sample_description',
        'sample_depth', 'depth_unit', 'sample_temperature', 'preservation_method', 'container_type', 'sample_quantity', 'quantity_unit', 'status', 'received_at_lab_at',
        'field_code', 'sampling_visit_id', 'collection_kind', 'composite_count', 'composite_parts', 'qc_kind', 'original_sample_id', 'collection_method',
        'planned_date', 'planned_time', 'collected_at', 'collected_timezone', 'time_unknown_reason', 'weather', 'team_member_ids', 'type_details',
        'is_filtered', 'filtered_where', 'filter_pore_um', 'depth_reference', 'depth_bottom', 'depth_top_m', 'depth_bottom_m',
        'latitude', 'longitude', 'gps_accuracy', 'site_distance_m', 'gps_source', 'gps_altitude', 'gps_captured_at', 'unplanned_reason', 'field_reasons',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'collected',
        'collection_kind' => 'grab',
        'qc_kind' => 'normal',
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'sample_type' => SampleType::class,
            'status' => SampleStatus::class,
            'qc_kind' => QcKind::class,
            'depth_reference' => DepthReference::class,
            'collection_date' => 'date',
            'planned_date' => 'date',
            'collected_at' => UtcDateTime::class,
            'entered_at' => UtcDateTime::class,
            'holding_ends_at' => UtcDateTime::class,
            'received_at_lab_at' => 'datetime',
            'sample_depth' => 'decimal:3',
            'depth_bottom' => 'decimal:3',
            'depth_top_m' => 'decimal:4',
            'depth_bottom_m' => 'decimal:4',
            'sample_temperature' => 'decimal:2',
            'sample_quantity' => 'decimal:4',
            'filter_pore_um' => 'decimal:3',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'gps_accuracy' => 'decimal:2',
            'site_distance_m' => 'integer',
            'composite_count' => 'integer',
            'composite_parts' => 'array',
            'team_member_ids' => 'array',
            'type_details' => 'array', 'field_reasons' => 'array', 'gps_altitude' => 'decimal:2', 'gps_captured_at' => UtcDateTime::class,
            'is_filtered' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function samplingSite(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class);
    }

    /** @return BelongsTo<SamplingVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(SamplingVisit::class, 'sampling_visit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /** The sample a field duplicate was taken from. @return BelongsTo<self, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_sample_id');
    }

    /** @return HasMany<self, $this> */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'original_sample_id');
    }

    /** @return HasMany<SampleContainer, $this> */
    public function containers(): HasMany
    {
        return $this->hasMany(SampleContainer::class)->orderBy('number');
    }

    /** @return HasMany<SampleReading, $this> */
    public function readings(): HasMany
    {
        return $this->hasMany(SampleReading::class)->orderBy('id');
    }

    /** @return HasMany<SampleStatusChange, $this> */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(SampleStatusChange::class)->orderBy('id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->whereNotNull('thumbnail_path')->orderBy('id');
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @return HasMany<QAQCRecord, $this> */
    public function qaqcRecords(): HasMany
    {
        return $this->hasMany(QAQCRecord::class);
    }

    /** @return HasMany<SampleTransfer, $this> */
    public function transfers(): HasMany
    {
        return $this->hasMany(SampleTransfer::class);
    }

    /** @return HasMany<IndexResult, $this> */
    public function indexResults(): HasMany
    {
        return $this->hasMany(IndexResult::class);
    }

    /**
     * The samples of the own projects, and what was sent to a laboratory of the person. An
     * analyst of a project gets only the second, and samples that have results already.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        if ($access->seesAll()) {
            return;
        }
        $laboratories = $access->laboratoryIds();
        $query->where(function (Builder $any) use ($access, $user, $laboratories) {
            $any->where(function (Builder $own) use ($access, $user) {
                $access->limitRecords($own);
                $own->where(fn (Builder $q) => $q
                    ->whereNotIn($q->qualifyColumn('project_id'), ProjectMember::query()->select('project_id')->where('user_id', $user->getKey())->where('member_role', ProjectMemberRole::Analyst))
                    ->orWhereHas('measurements'));
            });
            $laboratories === [] || $any->orWhereIn($any->qualifyColumn('id'), self::sentTo($laboratories));
        });
    }

    /** Samples with a container that was sent to one of these laboratories. @param  list<int>  $laboratories  @return Builder<SampleTransferItem> */
    private static function sentTo(array $laboratories): Builder
    {
        return SampleTransferItem::query()->select('sample_containers.sample_id')->join('sample_transfers', 'sample_transfers.id', '=', 'sample_transfer_items.sample_transfer_id')
            ->join('sample_containers', 'sample_containers.id', '=', 'sample_transfer_items.sample_container_id')->whereIn('sample_transfers.to_laboratory_id', $laboratories)->whereNotNull('sample_transfers.sent_at');
    }

    /** Taken from the environment: no quality control sample, and none that is only planned or was cancelled. @param  Builder<self>  $query */
    public function scopeEnvironmental(Builder $query): void
    {
        $query->where($query->qualifyColumn('qc_kind'), QcKind::Normal)
            ->whereNotIn($query->qualifyColumn('status'), [SampleStatus::Planned, SampleStatus::Cancelled]);
    }

    /** On the day of the organization. A sample with an unknown time counts on its day at the place. @param  Builder<self>  $query */
    public function scopeCollectedToday(Builder $query, string $timezone): void
    {
        $day = now($timezone);
        $query->where(fn (Builder $q) => $q
            ->whereBetween('collected_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->orWhere(fn (Builder $q) => $q->whereNull('collected_at')->whereBetween('collection_date', [$day->toDateString(), $day->toDateString().' 23:59:59'])));
    }

    public function isPlanned(): bool
    {
        return $this->status === SampleStatus::Planned;
    }

    public function hasResults(): bool
    {
        return $this->measurements()->exists() || $this->indexResults()->exists();
    }

    protected function tenantParents(): array
    {
        return [
            'project_id' => Project::class, 'sampling_site_id' => SamplingSite::class, 'sampling_visit_id' => SamplingVisit::class,
            'sampling_plan_point_id' => SamplingPlanPoint::class, 'original_sample_id' => self::class,
        ];
    }
}
