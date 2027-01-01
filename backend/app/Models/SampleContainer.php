<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CustodyCondition;
use App\Enums\CustodyState;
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
        'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by', 'exception_reason', 'field_uuid', 'parent_id', 'sub_kind',
    ];

    /** Changing one of these after the collection needs a reason. */
    public const PRESERVATION = ['preservation_method', 'preservation_chemical', 'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'amount' => 'decimal:3', 'preservation_ph' => 'decimal:2', 'storage_temperature' => 'decimal:2', 'preserved_at' => UtcDateTime::class,
            'last_condition' => CustodyCondition::class, 'last_event_id' => 'integer', 'last_event_at' => UtcDateTime::class,
            'custody_state' => CustodyState::class, 'was_sent' => 'boolean', 'on_hold' => 'boolean', 'amount_left' => 'decimal:6', 'custody_sequence' => 'integer'];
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

    /** @return BelongsTo<StoragePlace, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(StoragePlace::class, 'storage_place_id');
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class)->withTrashed();
    }

    /** The sent transfer that locks it. @return BelongsTo<SampleTransfer, $this> */
    public function openTransfer(): BelongsTo
    {
        return $this->belongsTo(SampleTransfer::class, 'open_transfer_id');
    }

    /** Of a sub-sample. @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('number');
    }

    /** @return HasMany<CustodySeal, $this> */
    public function seals(): HasMany
    {
        return $this->hasMany(CustodySeal::class)->orderByDesc('id');
    }

    /** @return HasMany<SampleTransferItem, $this> */
    public function transferItems(): HasMany
    {
        return $this->hasMany(SampleTransferItem::class)->orderByDesc('id');
    }

    /** What can still be used, in the unit of the container; NULL: the amount is not known. */
    public function left(): ?string
    {
        return $this->amount_left ?? $this->amount;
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

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class, 'parent_id' => self::class, 'storage_place_id' => StoragePlace::class, 'laboratory_id' => Laboratory::class, 'open_transfer_id' => SampleTransfer::class];
    }
}
