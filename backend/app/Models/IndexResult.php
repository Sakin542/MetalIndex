<?php

namespace App\Models;

use App\Enums\CalculationStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A calculated index value with its provenance. Results are never edited:
 * a new calculation adds a row and the old one may only be marked superseded.
 */
class IndexResult extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    protected $fillable = [
        'analysis_id',
        'pollution_index_id',
        'sampling_site_id',
        'sample_id',
        'result_value',
        'result_unit',
        'classification',
        'interpretation',
        'calculation_status',
        'methodology_version',
        'calculated_at',
        'calculated_by',
        'calculation_metadata',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'calculation_status' => 'completed',
    ];

    protected function casts(): array
    {
        return [
            'result_value' => 'decimal:10',
            'calculation_status' => CalculationStatus::class,
            'calculated_at' => 'datetime',
            'calculation_metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Analysis, $this> */
    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }

    /** @return BelongsTo<PollutionIndex, $this> */
    public function pollutionIndex(): BelongsTo
    {
        return $this->belongsTo(PollutionIndex::class);
    }

    /** @return BelongsTo<SamplingSite, $this> */
    public function samplingSite(): BelongsTo
    {
        return $this->belongsTo(SamplingSite::class);
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return BelongsTo<User, $this> */
    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }

    protected function mutableColumns(): array
    {
        return ['calculation_status', 'interpretation'];
    }

    protected function tenantParents(): array
    {
        return ['analysis_id' => Analysis::class, 'sampling_site_id' => SamplingSite::class, 'sample_id' => Sample::class, 'pollution_index_id' => PollutionIndex::class];
    }

    protected static function projectThrough(): array
    {
        return ['analysis'];
    }
}
