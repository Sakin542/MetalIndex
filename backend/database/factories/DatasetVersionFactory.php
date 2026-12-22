<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\DatasetVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<DatasetVersion>
 */
class DatasetVersionFactory extends Factory
{
    protected $model = DatasetVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dataset_id' => Dataset::factory(),
            'version_number' => 1,
            'file_path' => 'datasets/'.fake()->unique()->uuid().'.csv',
            'checksum' => hash('sha256', fake()->unique()->uuid()),
            'created_by' => User::factory(),
        ];
    }
}
