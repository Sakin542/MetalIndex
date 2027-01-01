<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;

/** The signature under the field record of a visit, or under a transfer of samples. It is not a certified electronic signature. */
class FieldSignature extends Model
{
    use PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'sample_transfer_id', 'uuid', 'revision', 'role', 'user_id', 'recorded_by', 'printed_name', 'method', 'image_path', 'signed_at', 'fingerprint', 'record', 'status'];

    protected function casts(): array
    {
        return ['signed_at' => UtcDateTime::class, 'revision' => 'integer'];
    }

    protected $attributes = ['status' => 'valid'];

    protected function alsoOf(): array
    {
        return ['sample_transfer_id' => SampleTransfer::class];
    }
}
