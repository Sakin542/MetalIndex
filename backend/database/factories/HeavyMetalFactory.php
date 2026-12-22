<?php

namespace Database\Factories;

use App\Models\HeavyMetal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<HeavyMetal>
 */
class HeavyMetalFactory extends Factory
{
    protected $model = HeavyMetal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Testium '.fake()->unique()->numberBetween(1, 999999),
            'symbol' => 'X'.fake()->unique()->lexify('??'),
            'atomic_number' => null,
            'is_active' => true,
        ];
    }
}
