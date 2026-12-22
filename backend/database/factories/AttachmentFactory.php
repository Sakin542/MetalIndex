<?php

namespace Database\Factories;

use App\Enums\AttachmentCategory;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'file_name' => $name = fake()->unique()->uuid().'.pdf',
            'original_name' => 'field-notes.pdf',
            'file_path' => 'attachments/'.$name,
            'mime_type' => 'application/pdf',
            'file_size' => fake()->numberBetween(1000, 5_000_000),
            'file_category' => AttachmentCategory::Document,
        ];
    }
}
