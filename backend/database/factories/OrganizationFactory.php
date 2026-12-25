<?php

namespace Database\Factories;

use App\Enums\OrganizationStatus;
use App\Enums\OrganizationType;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $name = fake()->unique()->company().' Research Institute',
            'code' => 'T'.fake()->unique()->numerify('######'),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 99999),
            'organization_type' => fake()->randomElement(OrganizationType::cases()),
            'email' => fake()->companyEmail(),
            'city' => fake()->city(),
            'country' => 'BD',
            'status' => OrganizationStatus::Active,
        ];
    }
}
