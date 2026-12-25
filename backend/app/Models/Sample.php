<?php

namespace App\Models;

use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical environmental sample collected at a sampling site.
 */
class Sample extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, SoftDeletes;

    protected $fillable = [
        'project_id',
        'sampling_site_id',
        'sample_code',
        'sample_type',
        'collection_date',
        'collection_time',
        'collected_by',
        'sample_description',
        'sample_depth',
        'depth_unit',
        'sample_temperature',
        'preservation_method',
        'container_type',
        'sample_quantity',
        'quantity_unit',
        'status',
        'received_at_lab_at',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'collected',
    ];

    protected function casts(): array
    {
        return [
            'sample_type' => SampleType::class,
            'status' => SampleStatus::class,
            'collection_date' => 'date',
            'sample_depth' => 'decimal:3',
            'sample_temperature' => 'decimal:2',
            'sample_quantity' => 'decimal:4',
            'received_at_lab_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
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

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sampling_site_id' => SamplingSite::class];
    }
}
