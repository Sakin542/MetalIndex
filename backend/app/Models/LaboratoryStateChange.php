<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who changed the state of a laboratory, instrument, method version or report, when and why. */
class LaboratoryStateChange extends Model
{
    use BelongsToOrganization, InLaboratory, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['laboratory_id', 'subject_type', 'subject_id', 'from_state', 'to_state', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['created_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $row) => $row->created_at ??= now());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class];
    }
}
