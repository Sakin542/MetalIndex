<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test permission '.fake()->unique()->numberBetween(1, 999999),
            'slug' => 'test.'.fake()->unique()->lexify('????????'),
            'module' => 'testing',
            'description' => fake()->sentence(),
        ];
    }
}
