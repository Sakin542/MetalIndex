<?php

namespace App\Models;

use App\Enums\QaqcRecordType;
use App\Enums\QaqcResultStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quality-control evidence (blank, duplicate, CRM, spike recovery, ...).
 * Once reviewed, the evidence is frozen; the review outcome stays editable.
 */
class QAQCRecord extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    protected $table = 'qaqc_records';

    protected $fillable = [
        'sample_id',
        'measurement_id',
        'laboratory_id',
        'analyst_id',
        'record_type',
        'parameter',
        'expected_value',
        'observed_value',
        'acceptance_criteria',
        'result_status',
        'corrective_action',
        'remarks',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'result_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'record_type' => QaqcRecordType::class,
            'result_status' => QaqcResultStatus::class,
            'expected_value' => 'decimal:10',
            'observed_value' => 'decimal:10',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return BelongsTo<Measurement, $this> */
    public function measurement(): BelongsTo
    {
        return $this->belongsTo(Measurement::class);
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function analyst(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analyst_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    protected function mutableColumns(): array
    {
        return ['result_status', 'corrective_action', 'remarks', 'reviewed_by', 'reviewed_at'];
    }

    protected function historyIsLocked(): bool
    {
        return $this->getRawOriginal('reviewed_at') !== null;
    }

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class, 'measurement_id' => Measurement::class, 'laboratory_id' => Laboratory::class];
    }

    protected static function projectThrough(): array
    {
        return ['sample', 'measurement'];
    }

    /** Without a sample or measurement it is about the laboratory, like its instruments. */
    protected static function visibleWithoutProject(): bool
    {
        return true;
    }
}
