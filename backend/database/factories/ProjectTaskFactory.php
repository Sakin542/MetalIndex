<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;

/** @extends TenantFactory<ProjectTask> */
class ProjectTaskFactory extends TenantFactory
{
    protected $model = ProjectTask::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'title' => fake()->sentence(3), 'created_by' => User::factory()];
    }
}
