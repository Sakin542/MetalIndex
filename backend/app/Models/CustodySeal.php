<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The number of a seal is used once in an organization, on a container or on a cooler. */
class CustodySeal extends Model
{
    use BelongsToOrganization, ProtectsScientificHistory;

    protected $fillable = ['number', 'sample_container_id', 'sample_transfer_id', 'applied_by', 'applied_at'];

    protected function casts(): array
    {
        return ['applied_at' => UtcDateTime::class];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    protected function tenantParents(): array
    {
        return ['sample_container_id' => SampleContainer::class, 'sample_transfer_id' => SampleTransfer::class];
    }
}
