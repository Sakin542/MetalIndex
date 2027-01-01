<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody who accredits laboratories, with the source of its name. None is there before a person adds it. */
class AccreditationBody extends Model
{
    use BelongsToOrganization, HasVersion;

    protected $fillable = ['name', 'short_name', 'country', 'source_name', 'source_url', 'checked_on', 'checked_by', 'created_by'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['checked_on' => 'date', 'version' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
