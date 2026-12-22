<?php

namespace Database\Factories;

use App\Enums\EnvironmentalMedium;
use App\Enums\PollutionIndexCategory;
use App\Models\PollutionIndex;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<PollutionIndex>
 */
class PollutionIndexFactory extends Factory
{
    protected $model = PollutionIndex::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test index '.fake()->unique()->numberBetween(1, 999999),
            'code' => 'T'.fake()->unique()->numerify('#####'),
            'category' => PollutionIndexCategory::Custom,
            'description' => fake()->sentence(),
            'formula_description' => 'Defined by the test.',
            'applicable_medium' => EnvironmentalMedium::Water,
            'version' => '1.0',
            'is_active' => true,
        ];
    }
}
