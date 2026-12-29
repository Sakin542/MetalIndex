<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** The filters of a list under a name. Only for the person who saved it. */
class SavedFilter extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['user_id', 'list', 'name', 'query'];
}
