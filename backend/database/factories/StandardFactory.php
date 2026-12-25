<?php

namespace Database\Factories;

use App\Enums\StandardStatus;
use App\Enums\StandardType;
use App\Models\Standard;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<Standard>
 */
class StandardFactory extends TenantFactory
{
    protected $model = Standard::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test standard '.fake()->unique()->numberBetween(1, 999999),
            'issuing_authority' => 'Test Authority',
            'standard_type' => StandardType::WaterQuality,
            'status' => StandardStatus::Active,
        ];
    }
}
