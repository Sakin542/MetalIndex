<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectObjective;

/** @extends TenantFactory<ProjectObjective> */
class ProjectObjectiveFactory extends TenantFactory
{
    protected $model = ProjectObjective::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'title' => fake()->sentence(4)];
    }
}
