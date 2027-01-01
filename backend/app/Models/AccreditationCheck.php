<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person looked at the official page of the accreditation body and wrote down what it says. */
class AccreditationCheck extends Model
{
    use BelongsToOrganization, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['accreditation_id', 'checked_on', 'result', 'effective_on', 'url', 'note', 'checked_by', 'request_key'];

    protected function casts(): array
    {
        return ['checked_on' => 'date', 'effective_on' => 'date', 'created_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $row) => $row->created_at ??= now());
    }

    /** @return BelongsTo<Accreditation, $this> */
    public function accreditation(): BelongsTo
    {
        return $this->belongsTo(Accreditation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public const RESULTS = ['valid', 'suspended', 'withdrawn', 'not_found'];

    protected function tenantParents(): array
    {
        return ['accreditation_id' => Accreditation::class];
    }
}
