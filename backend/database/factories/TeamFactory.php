<?php

namespace Database\Factories;

use App\Models\Team;

/** @extends TenantFactory<Team> */
class TeamFactory extends TenantFactory
{
    protected $model = Team::class;

    public function definition(): array
    {
        return [
            'name' => 'Team '.fake()->unique()->word(),
            'research_focus' => 'Heavy metals in river sediment',
        ];
    }
}
