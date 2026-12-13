<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_reports_a_healthy_api(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'MetalIndex API is running')
            ->assertJsonPath('data.application', 'MetalIndex')
            ->assertJsonPath('data.status', 'healthy')
            ->assertJsonPath('data.api_version', 'v1')
            ->assertJsonPath('data.checks.database.status', 'up')
            ->assertJsonStructure([
                'success', 'message',
                'data' => ['application', 'status', 'api_version', 'timestamp', 'checks' => ['database' => ['status', 'latency_ms']]],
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
