<?php

namespace App\Models;

use App\Enums\MilestoneCategory;
use App\Enums\MilestoneStatus;
use App\Models\Concerns\PartOfProjectPlan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One step on the timeline of a project. */
class ProjectMilestone extends Model
{
    use HasFactory, PartOfProjectPlan;

    protected $fillable = ['title', 'description', 'category', 'start_date', 'due_date', 'owner_id', 'status'];

    protected $attributes = ['status' => 'planned', 'version' => 1];

    protected function casts(): array
    {
        return ['category' => MilestoneCategory::class, 'status' => MilestoneStatus::class, 'start_date' => 'date', 'due_date' => 'date', 'version' => 'integer'];
    }

    /** Worked out, not stored: "today" is the day where the organization is. */
    public function isOverdue(string $today): bool
    {
        return in_array($this->status, MilestoneStatus::open(), true) && $this->due_date->toDateString() < $today;
    }
}
