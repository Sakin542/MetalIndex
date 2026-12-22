<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_metalindex_api_health_endpoint(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson([
                'success' => true,
                'message' => 'MetalIndex API is running successfully',
                'data' => [
                    'application' => 'MetalIndex',
                    'version' => config('metalindex.version'),
                    'status' => 'healthy',
                    'api_version' => 'v1',
                    'checks' => ['database' => ['status' => 'up']],
                ],
            ])
            ->assertJsonStructure([
                'success', 'message',
                'data' => ['application', 'version', 'status', 'api_version', 'timestamp', 'checks' => ['database' => ['status', 'latency_ms']]],
            ]);
    }

    // The database-down case lives in DatabaseOutageTest.

    public function test_root_url_points_to_the_api(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.health', url('/api/v1/health'));
    }
}
