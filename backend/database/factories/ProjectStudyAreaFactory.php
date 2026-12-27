<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectStudyArea;

/** @extends TenantFactory<ProjectStudyArea> */
class ProjectStudyAreaFactory extends TenantFactory
{
    protected $model = ProjectStudyArea::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['project_id' => Project::factory(), 'name' => fake()->city(), 'country' => 'BD'];
    }
}
