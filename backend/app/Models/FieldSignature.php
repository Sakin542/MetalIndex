<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;

/** A field record signature. It is not a certified electronic signature. */
class FieldSignature extends Model
{
    use PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'uuid', 'revision', 'role', 'user_id', 'recorded_by', 'printed_name', 'method', 'image_path', 'signed_at', 'fingerprint', 'record', 'status'];

    protected function casts(): array
    {
        return ['signed_at' => UtcDateTime::class, 'revision' => 'integer'];
    }

    protected $attributes = ['status' => 'valid'];
}
