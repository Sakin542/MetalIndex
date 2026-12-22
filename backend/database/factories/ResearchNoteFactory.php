<?php

namespace Database\Factories;

use App\Enums\ResearchNoteType;
use App\Models\Project;
use App\Models\ResearchNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<ResearchNote>
 */
class ResearchNoteFactory extends Factory
{
    protected $model = ResearchNote::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'content' => fake()->paragraphs(2, true),
            'note_type' => ResearchNoteType::Observation,
            'is_private' => false,
        ];
    }
}
