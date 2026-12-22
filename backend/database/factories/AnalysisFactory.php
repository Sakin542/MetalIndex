<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Enums\AnalysisType;
use App\Models\Analysis;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Analysis>
 */
class AnalysisFactory extends Factory
{
    protected $model = Analysis::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->sentence(3),
            'analysis_code' => 'AN-'.fake()->unique()->numerify('#####'),
            'analysis_type' => AnalysisType::PollutionIndex,
            'status' => AnalysisStatus::Draft,
            'created_by' => User::factory(),
        ];
    }
}
