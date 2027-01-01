<?php

namespace Tests;

use App\Models\Organization;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Origin of the React app, listed in SANCTUM_STATEFUL_DOMAINS (phpunit.xml). */
    protected const SPA_ORIGIN = 'http://localhost:5173';

    /** Most tests empty their database first, so they never start in one that is not for tests. */
    public function createApplication()
    {
        $app = parent::createApplication();
        $database = (string) config('database.connections.'.config('database.default').'.database');
        $database === ':memory:' || str_ends_with($database, '_testing') || throw new RuntimeException("Tests only run in a database whose name ends with _testing, not in {$database}. Check DB_DATABASE in this terminal.");

        return $app;
    }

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

    /** Everything after this in the test works inside this organization. Requests do not: see call(). */
    protected function useOrganization(Organization|int|null $organization): void
    {
        TenantContext::current()->enter($organization);
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    protected function inOrganization(Organization|int $organization, \Closure $callback): mixed
    {
        return TenantContext::current()->run($organization, $callback);
    }

    /** A request starts without an organization, like in reality; only its middleware may set one. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        return TenantContext::current()->platform(fn () => parent::call($method, $uri, $parameters, $cookies, $files, $server, $content));
    }
}
