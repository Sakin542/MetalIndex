<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** The last number that was given for one kind of sample ID. It only goes up; see SampleIds. */
class SampleCounter extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['scope', 'last_number'];

    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
