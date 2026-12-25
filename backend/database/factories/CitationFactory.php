<?php

namespace Database\Factories;

use App\Models\Citation;
use App\Models\Project;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<Citation>
 */
class CitationFactory extends TenantFactory
{
    protected $model = Citation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(6),
            'authors' => fake()->name().', '.fake()->name(),
            'publication_year' => (int) fake()->year(),
            'doi' => '10.'.fake()->unique()->numerify('####').'/test.'.fake()->unique()->numerify('######'),
        ];
    }
}
