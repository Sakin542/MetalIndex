<?php

namespace Database\Factories;

use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Sample>
 */
class SampleFactory extends Factory
{
    protected $model = Sample::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // The site comes first so the sample inherits its project (composite foreign key).
            'sampling_site_id' => SamplingSite::factory(),
            'project_id' => fn (array $attributes) => SamplingSite::query()->whereKey($attributes['sampling_site_id'])->value('project_id'),
            'sample_code' => 'SMP-'.fake()->unique()->numerify('######'),
            'sample_type' => SampleType::SurfaceWater,
            'collection_date' => fake()->dateTimeBetween('-1 year', '-1 day')->format('Y-m-d'),
            'collected_by' => User::factory(),
            'status' => SampleStatus::Collected,
        ];
    }
}
