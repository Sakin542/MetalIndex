<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class AccessTestCase extends TestCase
{
    use RefreshDatabase;

    protected const API = '/api/v1';

    protected const PASSWORD = UserFactory::PASSWORD;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        Notification::fake();
    }

    protected function user(UserRole $role = UserRole::Viewer, array $attributes = []): User
    {
        return User::factory()->withRoles($role)->create($attributes);
    }

    protected function signIn(UserRole $role = UserRole::Admin): User
    {
        $user = $this->user($role);
        $this->fromSpa()->actingAs($user);

        return $user;
    }

    /** Stores a session row like the database driver does. */
    protected function sessionFor(User $user, ?string $id = null): string
    {
        config(['session.driver' => 'database']);
        $id ??= Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'ip_address' => '203.0.113.9',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36',
            'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);

        return $id;
    }

    protected function lastLog(string $action): ActivityLog
    {
        $log = ActivityLog::query()->withoutGlobalScopes()->where('action', $action)->latest('id')->first();
        $this->assertNotNull($log, "No activity log entry [{$action}].");

        return $log;
    }
}
