<?php

namespace App\Models;

use App\Models\Concerns\PartOfProjectPlan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Where a project works. The boundary is optional. */
class ProjectStudyArea extends Model
{
    use HasFactory, PartOfProjectPlan;

    protected $fillable = ['name', 'description', 'country', 'division', 'district', 'subdistrict', 'land_use', 'pollution_sources', 'boundary', 'area_km2'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['boundary' => 'array', 'area_km2' => 'float', 'version' => 'integer'];
    }
}
