<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** One setting that differs from its default. Read them through OrganizationSettingsService. */
class OrganizationSetting extends Model
{
    use BelongsToOrganization;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
