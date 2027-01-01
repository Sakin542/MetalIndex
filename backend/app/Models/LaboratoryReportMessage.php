<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question or answer about a report. It stays with it. */
class LaboratoryReportMessage extends Model
{
    use BelongsToOrganization, ProtectsScientificHistory;

    public $timestamps = false;

    protected $fillable = ['laboratory_report_id', 'kind', 'text', 'user_id', 'request_key'];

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
        return ['laboratory_report_id' => LaboratoryReport::class];
    }
}
