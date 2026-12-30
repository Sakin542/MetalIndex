<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CustodyCondition;
use App\Models\Concerns\PartOfSample;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One bottle, jar or bag of a sample, how it was preserved, and who has it now. A removed one
 * stays in the table: its number, its code and its custody history must not go to another one.
 */
class SampleContainer extends Model
{
    use PartOfSample, SoftDeletes;

    protected $fillable = [
        'sample_id', 'number', 'type', 'amount', 'unit', 'purpose', 'condition', 'storage_place', 'preservation_method', 'preservation_chemical',
        'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by', 'exception_reason', 'field_uuid',
    ];

    /** Changing one of these after the collection needs a reason. */
    public const PRESERVATION = ['preservation_method', 'preservation_chemical', 'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'amount' => 'decimal:3', 'preservation_ph' => 'decimal:2', 'storage_temperature' => 'decimal:2', 'preserved_at' => UtcDateTime::class,
            'last_condition' => CustodyCondition::class, 'last_event_id' => 'integer', 'last_event_at' => UtcDateTime::class];
    }

    /** @return BelongsTo<User, $this> */
    public function preserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preserved_by');
    }

    /** Who has it now. @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /** The code in use. @return HasOne<TrackingCode, $this> */
    public function code(): HasOne
    {
        return $this->hasOne(TrackingCode::class, 'active_container_id');
    }

    /** Every code it ever had. @return HasMany<TrackingCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(TrackingCode::class)->orderBy('id');
    }

    /** @return HasMany<CustodyEvent, $this> */
    public function custodyEvents(): HasMany
    {
        return $this->hasMany(CustodyEvent::class)->orderBy('id');
    }
}
