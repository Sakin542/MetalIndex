<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\PartOfSample;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One bottle, jar or bag of a sample, and how it was preserved. STEP 15 gives it a QR code. */
class SampleContainer extends Model
{
    use PartOfSample;

    protected $fillable = [
        'sample_id', 'number', 'type', 'amount', 'unit', 'purpose', 'condition', 'storage_place', 'preservation_method', 'preservation_chemical',
        'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by', 'exception_reason',
    ];

    /** Changing one of these after the collection needs a reason. */
    public const PRESERVATION = ['preservation_method', 'preservation_chemical', 'preservation_amount', 'preservation_ph', 'storage_temperature', 'preserved_at', 'preserved_by'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'amount' => 'decimal:3', 'preservation_ph' => 'decimal:2', 'storage_temperature' => 'decimal:2', 'preserved_at' => UtcDateTime::class];
    }

    /** @return BelongsTo<User, $this> */
    public function preserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preserved_by');
    }
}
