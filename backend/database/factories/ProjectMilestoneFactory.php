<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectMilestone;

/** @extends TenantFactory<ProjectMilestone> */
class ProjectMilestoneFactory extends TenantFactory
{
    protected $model = ProjectMilestone::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'title' => fake()->sentence(3), 'category' => 'sampling', 'start_date' => '2026-02-01', 'due_date' => '2026-03-01'];
    }
}
