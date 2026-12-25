<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\AnalyticalMethod;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<AnalyticalMethod>
 */
class AnalyticalMethodFactory extends TenantFactory
{
    protected $model = AnalyticalMethod::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test method '.fake()->unique()->numberBetween(1, 99999),
            'method_code' => 'M-'.fake()->unique()->numerify('#####'),
            'technique' => fake()->randomElement(['ICP-MS', 'ICP-OES', 'AAS', 'XRF']),
            'version' => '1.0',
            'status' => RecordStatus::Active,
        ];
    }
}
