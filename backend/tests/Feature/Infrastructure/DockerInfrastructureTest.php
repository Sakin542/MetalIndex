<?php

namespace Tests\Feature\Infrastructure;

use PDO;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Throwable;

/**
 * Checks the docker-compose services from the host. Read-only: it never
 * writes to or migrates the development database.
 *
 * Skipped unless enabled, because CI and other machines may not run Docker:
 *
 *   docker compose up -d
 *   RUN_DOCKER_TESTS=true php artisan test --group=docker
 *   (PowerShell: $env:RUN_DOCKER_TESTS="true"; php artisan test --group=docker)
 */
#[Group('docker')]
class DockerInfrastructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! filter_var(getenv('RUN_DOCKER_TESTS'), FILTER_VALIDATE_BOOLEAN)) {
            $this->markTestSkipped('Set RUN_DOCKER_TESTS=true with the Docker stack running.');
        }
    }

    private function mysql(): PDO
    {
        $host = getenv('DOCKER_MYSQL_HOST') ?: '127.0.0.1';
        $port = getenv('DOCKER_MYSQL_PORT') ?: '3307';

        return new PDO(
            "mysql:host={$host};port={$port}",
            getenv('DOCKER_MYSQL_USER') ?: 'root',
            getenv('DOCKER_MYSQL_PASSWORD') ?: 'root123',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
    }

    public function test_mysql_8_4_accepts_root_connections_on_port_3307(): void
    {
        $version = $this->mysql()->query('SELECT VERSION()')->fetchColumn();

        $this->assertStringStartsWith('8.4', $version);
    }

    public function test_the_development_and_testing_databases_exist(): void
    {
        $databases = $this->mysql()->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);

        $this->assertContains('metalindex', $databases);
        $this->assertContains('metalindex_testing', $databases);
    }

    public function test_the_development_database_is_migrated(): void
    {
        $tables = $this->mysql()->query('SHOW TABLES FROM `metalindex`')->fetchAll(PDO::FETCH_COLUMN);

        foreach (['users', 'sessions', 'password_reset_tokens', 'roles', 'role_user', 'heavy_metals', 'standards', 'standard_limits', 'projects', 'samples', 'measurements', 'migrations'] as $table) {
            $this->assertContains($table, $tables, "Missing table {$table}; run php artisan migrate.");
        }
    }

    public function test_phpmyadmin_serves_its_login_page_on_port_8080(): void
    {
        $url = getenv('DOCKER_PMA_URL') ?: 'http://127.0.0.1:8080/';

        try {
            $html = file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
        } catch (Throwable $e) {
            $this->fail("phpMyAdmin is not reachable at {$url}: {$e->getMessage()}");
        }

        $this->assertStringContainsString('phpMyAdmin', (string) $html);
    }
}
