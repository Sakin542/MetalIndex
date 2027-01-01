<?php

namespace Database\Factories;

use App\Enums\LaboratoryState;
use App\Models\Laboratory;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<Laboratory>
 */
class LaboratoryFactory extends TenantFactory
{
    protected $model = Laboratory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Environmental Laboratory',
            'laboratory_code' => 'LAB-'.fake()->unique()->numerify('####'),
            'country' => 'BD',
            'status' => LaboratoryState::Active,
        ];
    }
}
