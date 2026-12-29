<?php

namespace Database\Factories;

use App\Models\PreservationRule;
use App\Models\User;

/**
 * Made-up numbers for tests; never used by seeders.
 *
 * @extends TenantFactory<PreservationRule>
 */
class PreservationRuleFactory extends TenantFactory
{
    protected $model = PreservationRule::class;

    public function definition(): array
    {
        return ['series' => fake()->uuid(), 'version' => 1, 'is_active' => true, 'sample_type' => 'groundwater', 'holding_hours' => 100, 'source' => 'Test method 1', 'created_by' => User::factory()];
    }
}
