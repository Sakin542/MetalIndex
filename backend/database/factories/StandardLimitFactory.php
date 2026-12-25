<?php

namespace Database\Factories;

use App\Enums\EnvironmentalMedium;
use App\Models\HeavyMetal;
use App\Models\Standard;
use App\Models\StandardLimit;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<StandardLimit>
 */
class StandardLimitFactory extends TenantFactory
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
