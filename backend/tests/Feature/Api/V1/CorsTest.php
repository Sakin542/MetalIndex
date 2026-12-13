<?php

namespace Tests\Feature\Api\V1;

use Tests\TestCase;

class CorsTest extends TestCase
{
    private const FRONTEND = 'http://localhost:5173';

    public function test_preflight_from_the_frontend_origin_is_allowed_with_credentials(): void
    {
        $this->call('OPTIONS', '/api/v1/metals', server: [
            'HTTP_ORIGIN' => self::FRONTEND,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type, authorization',
        ])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
    }

    public function test_actual_requests_from_the_frontend_receive_cors_headers(): void
    {
        $this->getJson('/api/v1/health', ['Origin' => self::FRONTEND])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND);
    }

    public function test_other_origins_are_never_allowed(): void
    {
        $response = $this->getJson('/api/v1/health', ['Origin' => 'https://evil.example']);

        // With a single configured origin the header always names that origin,
        // so browsers block any other site.
        $this->assertNotSame('https://evil.example', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_origins_come_from_the_environment_and_wildcard_is_dropped_with_credentials(): void
    {
        $config = $this->loadCorsConfigWith('*, https://app.example.org ,http://localhost:5173', 'true');

        $this->assertSame(['https://app.example.org', 'http://localhost:5173'], $config['allowed_origins']);
        $this->assertTrue($config['supports_credentials']);
    }

    public function test_wildcard_is_kept_only_when_credentials_are_disabled(): void
    {
        $config = $this->loadCorsConfigWith('*', 'false');

        $this->assertSame(['*'], $config['allowed_origins']);
        $this->assertFalse($config['supports_credentials']);
    }

    private function loadCorsConfigWith(string $origins, string $credentials): array
    {
        $vars = ['CORS_ALLOWED_ORIGINS' => $origins, 'CORS_SUPPORTS_CREDENTIALS' => $credentials];
        $previous = [];

        foreach ($vars as $key => $value) {
            $previous[$key] = getenv($key);
            putenv("{$key}={$value}");
            $_ENV[$key] = $_SERVER[$key] = $value;
        }

        try {
            return require config_path('cors.php');
        } finally {
            foreach ($previous as $key => $value) {
                putenv($value === false ? $key : "{$key}={$value}");
                if ($value === false) {
                    unset($_ENV[$key], $_SERVER[$key]);
                } else {
                    $_ENV[$key] = $_SERVER[$key] = $value;
                }
            }
        }
    }
}
