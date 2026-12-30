<?php

namespace App\Models;

use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;

/** A problem of a visit, worked out again after each change. */
class FieldValidationResult extends Model
{
    use PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'sample_id', 'sampling_site_id', 'rule', 'level', 'field', 'message', 'reason'];

    protected function casts(): array
    {
        return [];
    }

    protected function alsoOf(): array
    {
        return ['sample_id' => Sample::class, 'sampling_site_id' => SamplingSite::class];
    }
}
