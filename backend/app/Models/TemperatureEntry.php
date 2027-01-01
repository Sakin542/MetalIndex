<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A temperature that a person read and typed in. Nothing here is measured automatically. */
class TemperatureEntry extends Model
{
    use BelongsToOrganization, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = ['storage_place_id', 'sample_transfer_id', 'cooler', 'value', 'thermometer', 'measured_at', 'range_min', 'range_max', 'is_outside', 'note', 'user_id', 'request_key'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'range_min' => 'decimal:2', 'range_max' => 'decimal:2', 'measured_at' => UtcDateTime::class, 'is_outside' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function tenantParents(): array
    {
        return ['storage_place_id' => StoragePlace::class, 'sample_transfer_id' => SampleTransfer::class];
    }
}
