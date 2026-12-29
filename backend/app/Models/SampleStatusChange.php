<?php

namespace App\Models;

use App\Enums\SampleStatus;
use App\Models\Concerns\PartOfSample;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the status history. It can be added, and never changed or deleted. */
class SampleStatusChange extends Model
{
    use PartOfSample, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = ['sample_id', 'from_status', 'to_status', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['from_status' => SampleStatus::class, 'to_status' => SampleStatus::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
