<?php

namespace Database\Factories;

use App\Models\Metal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Metal>
 */
class MetalFactory extends Factory
{
    protected $model = Metal::class;

    public function definition(): array
    {
        return [
            'symbol' => fake()->unique()->regexify('[A-Z][a-z]'),
            'name' => ucfirst(fake()->unique()->lexify('????????ium')),
            'atomic_number' => fake()->unique()->numberBetween(1, 118),
            'atomic_weight' => fake()->randomFloat(4, 1, 295),
        ];
    }
}
