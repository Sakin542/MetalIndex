<?php

namespace Database\Factories;

use App\Models\Analysis;
use App\Models\AnalysisVersion;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<AnalysisVersion>
 */
class AnalysisVersionFactory extends TenantFactory
{
    protected $model = AnalysisVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'analysis_id' => Analysis::factory(),
            'version_number' => 1,
            'parameters' => ['test' => true],
            'created_by' => User::factory(),
        ];
    }
}
