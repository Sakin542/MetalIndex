<?php

namespace Database\Factories;

use App\Models\Analysis;
use App\Models\AnalysisVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<AnalysisVersion>
 */
class AnalysisVersionFactory extends Factory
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
