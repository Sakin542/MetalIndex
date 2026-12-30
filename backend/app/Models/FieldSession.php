<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visit on one phone: when it was prepared, and what waits there. */
class FieldSession extends Model
{
    use PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'field_device_id', 'user_id', 'prepared_at', 'last_sync_at', 'waiting', 'drafts'];

    protected function casts(): array
    {
        return ['prepared_at' => UtcDateTime::class, 'last_sync_at' => UtcDateTime::class, 'waiting' => 'integer', 'drafts' => 'integer'];
    }

    /** @return BelongsTo<FieldDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(FieldDevice::class, 'field_device_id');
    }

    protected function alsoOf(): array
    {
        return ['field_device_id' => FieldDevice::class];
    }
}
