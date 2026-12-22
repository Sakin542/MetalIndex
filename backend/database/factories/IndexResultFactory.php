<?php

namespace Database\Factories;

use App\Enums\CalculationStatus;
use App\Models\Analysis;
use App\Models\IndexResult;
use App\Models\PollutionIndex;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<IndexResult>
 */
class IndexResultFactory extends Factory
{
    protected $model = IndexResult::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'analysis_id' => Analysis::factory(),
            'pollution_index_id' => PollutionIndex::factory(),
            'result_value' => (string) fake()->randomFloat(4, 0, 200),
            'calculation_status' => CalculationStatus::Completed,
            'methodology_version' => '1.0',
            'calculated_at' => now(),
            'calculation_metadata' => ['source' => 'factory'],
        ];
    }
}
