<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\FieldReading;
use App\Models\Concerns\PartOfSample;
use Illuminate\Database\Eloquent\Model;

/** One value measured in the field, e.g. pH 7.2. */
class SampleReading extends Model
{
    use PartOfSample;

    protected $fillable = ['sample_id', 'parameter', 'value', 'unit', 'instrument', 'measured_at'];

    protected function casts(): array
    {
        return ['parameter' => FieldReading::class, 'value' => 'decimal:4', 'measured_at' => UtcDateTime::class];
    }
}
