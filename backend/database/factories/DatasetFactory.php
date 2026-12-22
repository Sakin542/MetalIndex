<?php

namespace Database\Factories;

use App\Enums\DatasetSourceType;
use App\Enums\DatasetStatus;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Dataset>
 */
class DatasetFactory extends Factory
{
    protected $model = Dataset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->sentence(3),
            'dataset_code' => 'DS-'.fake()->unique()->numerify('#####'),
            'source_type' => DatasetSourceType::Upload,
            'file_format' => 'csv',
            'uploaded_by' => User::factory(),
            'status' => DatasetStatus::Draft,
        ];
    }
}
