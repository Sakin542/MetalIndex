<?php

namespace Database\Factories;

use App\Enums\ConcentrationUnit;
use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Models\Metal;
use App\Models\Standard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Standard>
 */
class StandardFactory extends Factory
{
    protected $model = Standard::class;

    /** A water-quality guideline value. */
    public function definition(): array
    {
        return [
            'metal_id' => Metal::factory(),
            'medium' => EnvironmentalMedium::Water,
            'reference_type' => ReferenceType::Guideline,
            'authority' => 'Authority '.fake()->unique()->numberBetween(1, 99999),
            'value' => fake()->randomFloat(4, 0.001, 5),
            'unit' => ConcentrationUnit::MilligramPerLitre,
            'source' => fake()->sentence(),
            'effective_date' => fake()->dateTimeBetween('-20 years', 'yesterday')->format('Y-m-d'),
        ];
    }

    /** A soil/sediment background value. */
    public function background(): static
    {
        return $this->state(fn () => [
            'medium' => EnvironmentalMedium::Solid,
            'reference_type' => ReferenceType::Background,
            'value' => fake()->randomFloat(2, 0.1, 1000),
            'unit' => ConcentrationUnit::MilligramPerKilogram,
        ]);
    }
}
