<?php

namespace Database\Factories;

use App\Enums\EnvironmentalMedium;
use App\Models\HeavyMetal;
use App\Models\Standard;
use App\Models\StandardLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<StandardLimit>
 */
class StandardLimitFactory extends Factory
{
    protected $model = StandardLimit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'standard_id' => Standard::factory(),
            'heavy_metal_id' => HeavyMetal::factory(),
            'environmental_medium' => EnvironmentalMedium::Water,
            'limit_value' => (string) fake()->randomFloat(4, 0.001, 1),
            'unit' => 'mg/L',
        ];
    }
}
