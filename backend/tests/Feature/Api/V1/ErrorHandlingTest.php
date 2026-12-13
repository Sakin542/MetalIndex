<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Every failure on an API route must come back as the standard JSON error
 * envelope, with the right status code and nothing sensitive inside.
 */
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_endpoint_returns_json_404(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'The requested endpoint was not found.']);
    }

    public function test_missing_resource_returns_json_404_naming_the_resource(): void
    {
        $this->getJson('/api/v1/metals/999999')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Metal not found.']);
    }

    public function test_unsupported_method_returns_405(): void
    {
        $this->deleteJson('/api/v1/health')
            ->assertStatus(405)
            ->assertJsonPath('success', false);
    }

    public function test_malformed_json_body_returns_400(): void
    {
        $this->call('POST', '/api/v1/metals', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], '{"symbol": "Pb",')
            ->assertStatus(400)
            ->assertExactJson(['success' => false, 'message' => 'The request body contains malformed JSON.']);
    }

    public function test_api_answers_json_even_when_client_asks_for_html(): void
    {
        $this->get('/api/v1/metals/999999', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('success', false);
    }

    public function test_server_errors_hide_internal_details_in_production(): void
    {
        $this->registerFailingRoute();
        $this->app['env'] = 'production';
        config(['app.debug' => true]); // even if debug is switched on by mistake

        $response = $this->getJson('/api/v1/_test/failure')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'An unexpected server error occurred. Please try again later.',
            ]);

        $this->assertStringNotContainsString('secret-internal-detail', $response->getContent());
    }

    public function test_server_errors_include_debug_details_in_local_debug_mode(): void
    {
        $this->registerFailingRoute();
        config(['app.debug' => true]);

        $this->getJson('/api/v1/_test/failure')
            ->assertStatus(500)
            ->assertJsonPath('debug.exception', RuntimeException::class)
            ->assertJsonPath('debug.message', 'secret-internal-detail');
    }

    // Database outages (503) are covered in DatabaseOutageTest.

    public function test_write_endpoints_are_forbidden_when_writes_are_closed(): void
    {
        config(['metalindex.api.open_writes' => false]);

        $this->postJson('/api/v1/metals', ['symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Write access is disabled until authentication is enabled for this API.');

        $this->assertDatabaseCount('metals', 0);
    }

    public function test_rate_limit_returns_429_with_retry_after(): void
    {
        config(['metalindex.api.rate_limit' => 2]);

        $this->getJson('/api/v1/health')->assertOk();
        $this->getJson('/api/v1/health')->assertOk();

        $this->getJson('/api/v1/health')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Too many requests. Please slow down and try again shortly.');
    }

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/health')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('X-Powered-By');
    }

    private function registerFailingRoute(): void
    {
        Route::middleware('api')->get('/api/v1/_test/failure', function () {
            throw new RuntimeException('secret-internal-detail');
        });
    }
}
