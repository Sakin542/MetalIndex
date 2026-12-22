<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Laboratory;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Laboratory>
 */
class LaboratoryFactory extends Factory
{
    protected $model = Laboratory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->company().' Environmental Laboratory',
            'laboratory_code' => 'LAB-'.fake()->unique()->numerify('####'),
            'country' => 'BD',
            'status' => RecordStatus::Active,
        ];
    }
}
