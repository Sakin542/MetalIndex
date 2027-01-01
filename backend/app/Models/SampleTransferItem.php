<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CustodyCondition;
use App\Enums\ItemResult;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One container of a transfer, what was found on arrival and what became of it. */
class SampleTransferItem extends Model
{
    use BelongsToOrganization;

    /** What a laboratory fills in for a container. */
    public const CHECKS = ['condition', 'seal_state', 'label_readable', 'amount_enough', 'container_correct', 'preservation_ok', 'ph', 'arrival_temperature', 'thermometer', 'reason', 'laboratory_number', 'result'];

    protected $fillable = [
        'sample_transfer_id', 'sample_container_id', 'open_container_id', 'cooler', 'counted_by', 'counted_at', ...self::CHECKS, 'temperature_ok', 'holding_minutes_left', 'laboratory_id', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'result' => ItemResult::class, 'condition' => CustodyCondition::class, 'counted_at' => UtcDateTime::class, 'decided_at' => UtcDateTime::class, 'ph' => 'decimal:2', 'arrival_temperature' => 'decimal:2',
            'label_readable' => 'boolean', 'amount_enough' => 'boolean', 'container_correct' => 'boolean', 'preservation_ok' => 'boolean', 'temperature_ok' => 'boolean', 'holding_minutes_left' => 'integer',
        ];
    }

    /** @return BelongsTo<SampleTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(SampleTransfer::class, 'sample_transfer_id');
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    protected function tenantParents(): array
    {
        return ['sample_transfer_id' => SampleTransfer::class, 'sample_container_id' => SampleContainer::class, 'laboratory_id' => Laboratory::class];
    }
}
