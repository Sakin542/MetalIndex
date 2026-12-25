<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<Project>
 */
class ProjectFactory extends TenantFactory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_manager_id' => User::factory(),
            'name' => fake()->sentence(4),
            'project_code' => 'PRJ-'.fake()->unique()->numerify('#####'),
            'description' => fake()->paragraph(),
            'start_date' => fake()->dateTimeBetween('-2 years', '-1 month')->format('Y-m-d'),
            'status' => ProjectStatus::Active,
        ];
    }
}
