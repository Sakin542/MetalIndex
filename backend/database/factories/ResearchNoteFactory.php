<?php

namespace Database\Factories;

use App\Enums\ResearchNoteType;
use App\Models\Project;
use App\Models\ResearchNote;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<ResearchNote>
 */
class ResearchNoteFactory extends TenantFactory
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
