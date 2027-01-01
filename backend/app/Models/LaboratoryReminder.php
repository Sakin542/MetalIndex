<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\InLaboratory;
use Illuminate\Database\Eloquent\Model;

/** A reminder that was sent. The same one is never sent twice. */
class LaboratoryReminder extends Model
{
    use BelongsToOrganization, InLaboratory;

    public $timestamps = false;

    protected $fillable = ['laboratory_id', 'reminder_key'];

    protected function casts(): array
    {
        return ['created_at' => UtcDateTime::class];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $row) => $row->created_at ??= now());
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class];
    }
}
