<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Origin of the React app, listed in SANCTUM_STATEFUL_DOMAINS (phpunit.xml). */
    protected const SPA_ORIGIN = 'http://localhost:5173';

    /**
     * Makes the next requests look like they come from the React SPA, so
     * Sanctum starts a session for them (stateful, cookie-based auth).
     */
    protected function fromSpa(): static
    {
        return $this->withHeaders([
            'Origin' => self::SPA_ORIGIN,
            'Referer' => self::SPA_ORIGIN.'/',
        ]);
    }

    /** Signs in as a verified administrator (may manage reference data). */
    protected function actingAsAdmin(): User
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }
}
