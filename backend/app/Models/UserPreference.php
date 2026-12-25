<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How one person wants dates, numbers and results shown. NULL = as the organization does. */
class UserPreference extends Model
{
    protected $fillable = ['timezone', 'language', 'date_format', 'number_format', 'water_unit', 'soil_sediment_unit', 'muted_notifications'];

    protected function casts(): array
    {
        return ['muted_notifications' => 'array'];
    }
}
