<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a sample's chain of custody. Append-only: only the receipt
 * (received_by, sample_condition, remarks) can be completed afterwards.
 */
class SampleTransfer extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    protected $fillable = [
        'sample_id',
        'transferred_by',
        'received_by',
        'from_location',
        'to_location',
        'transfer_date',
        'transfer_condition',
        'sample_condition',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    protected function mutableColumns(): array
    {
        return $this->getRawOriginal('received_by') === null ? ['received_by', 'sample_condition', 'remarks'] : [];
    }

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class];
    }

    protected static function projectThrough(): array
    {
        return ['sample'];
    }
}
