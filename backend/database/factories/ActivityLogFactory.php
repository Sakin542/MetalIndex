<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<ActivityLog>
 */
class ActivityLogFactory extends TenantFactory
{
    protected $model = ActivityLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'action' => 'created',
            'module' => 'projects',
            'description' => 'Test activity',
        ];
    }
}
