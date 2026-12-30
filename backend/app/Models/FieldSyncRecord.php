<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\FieldRecordKind;
use App\Models\Concerns\PartOfVisit;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One thing a phone sent, and what became of it. It keeps the content only while a decision or the rest of a photo is missing. */
class FieldSyncRecord extends Model
{
    use PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'field_device_id', 'user_id', 'request_key', 'uuid', 'kind', 'status', 'code', 'message', 'payload', 'result', 'file_path', 'recorded_at'];

    protected static function booted(): void
    {
        static::deleted(fn (self $row) => DB::afterCommit(fn () => TenantFiles::delete($row->file_path)));
    }

    protected function casts(): array
    {
        return ['kind' => FieldRecordKind::class, 'payload' => 'array', 'result' => 'array', 'recorded_at' => UtcDateTime::class, 'decided_at' => UtcDateTime::class];
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    protected function alsoOf(): array
    {
        return ['field_device_id' => FieldDevice::class];
    }
}
