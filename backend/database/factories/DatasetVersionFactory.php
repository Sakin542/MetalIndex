<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\DatasetVersion;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<DatasetVersion>
 */
class DatasetVersionFactory extends TenantFactory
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
