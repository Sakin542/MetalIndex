<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checks the services the API depends on. Results only say up/down:
 * connection errors are logged, never returned to the client.
 */
class HealthService
{
    /**
     * @return array{healthy: bool, checks: array<string, array<string, mixed>>}
     */
    public function check(): array
    {
        $checks = [
            'database' => $this->database(),
        ];

        $healthy = collect($checks)->every(fn (array $check) => $check['status'] === 'up');

        return ['healthy' => $healthy, 'checks' => $checks];
    }

    /**
     * @return array{status: string, latency_ms?: float}
     */
    private function database(): array
    {
        $started = hrtime(true);

        try {
            DB::connection()->select('select 1');

            return [
                'status' => 'up',
                'latency_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'down'];
        }
    }
}
