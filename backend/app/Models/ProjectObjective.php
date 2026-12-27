<?php

namespace App\Models;

use App\Enums\ObjectiveStatus;
use App\Models\Concerns\PartOfProjectPlan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** What a project wants to find out or reach. */
class ProjectObjective extends Model
{
    use HasFactory, PartOfProjectPlan;

    protected $fillable = ['title', 'description', 'position', 'owner_id', 'status', 'target_date', 'success_measure'];

    protected $attributes = ['status' => 'not_started', 'position' => 0, 'version' => 1];

    protected function casts(): array
    {
        return ['status' => ObjectiveStatus::class, 'target_date' => 'date', 'position' => 'integer', 'version' => 'integer'];
    }
}
