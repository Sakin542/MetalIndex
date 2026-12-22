<?php

namespace Database\Factories;

use App\Enums\EnvironmentalMedium;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<SamplingSite>
 */
class SamplingSiteFactory extends Factory
{
    protected $model = SamplingSite::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'site_code' => 'S-'.fake()->unique()->numerify('#####'),
            'site_name' => fake()->streetName().' monitoring point',
            'site_type' => SiteType::River,
            'latitude' => fake()->latitude(20.5, 26.5),
            'longitude' => fake()->longitude(88.0, 92.7),
            'country' => 'BD',
            'sampling_environment' => EnvironmentalMedium::Water,
            'site_status' => SiteStatus::Active,
            'created_by' => User::factory(),
        ];
    }
}
