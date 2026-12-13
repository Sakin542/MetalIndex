<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Behaviour while the database cannot be reached.
 *
 * Deliberately does not use RefreshDatabase: these tests swap the default
 * connection, which must not happen inside a test transaction.
 */
class DatabaseOutageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 256.0.0.1 is not a valid IPv4 address, so the connection fails
        // immediately (driver error 2002) on every operating system.
        config([
            'app.debug' => false,
            'database.connections.unreachable' => [
                ...config('database.connections.mysql'),
                'host' => '256.0.0.1',
                'port' => 3306,
                'username' => 'nobody',
                'password' => 'not-a-real-password',
            ],
            'database.default' => 'unreachable',
        ]);
        DB::purge('unreachable');
    }

    public function test_health_endpoint_reports_degraded_status_with_503(): void
    {
        $response = $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'MetalIndex API is running with degraded services')
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database', ['status' => 'down']);

        $this->assertLeaksNothing($response->getContent());
    }

    public function test_data_endpoints_return_503_without_sql_or_credentials(): void
    {
        $response = $this->getJson('/api/v1/metals')
            ->assertStatus(503)
            ->assertExactJson([
                'success' => false,
                'message' => 'The database service is currently unavailable. Please try again later.',
            ]);

        $this->assertLeaksNothing($response->getContent());
    }

    private function assertLeaksNothing(string $body): void
    {
        foreach (['SQLSTATE', 'not-a-real-password', 'nobody', '256.0.0.1', 'select'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $body);
        }
    }
}
