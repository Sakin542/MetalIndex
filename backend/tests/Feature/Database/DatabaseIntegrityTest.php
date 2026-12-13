<?php

namespace Tests\Feature\Database;

use App\Exceptions\ApiExceptionRenderer;
use App\Models\Metal;
use App\Models\Standard;
use App\Services\MetalService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Transactions, constraints and seeders, independent of HTTP validation.
 */
class DatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_metal_with_standards_is_atomic(): void
    {
        $duplicate = ['medium' => 'water', 'reference_type' => 'guideline', 'authority' => 'WHO', 'value' => 0.01, 'unit' => 'mg/L'];

        try {
            // Bypasses request validation on purpose: the second standard breaks
            // the unique index, which must roll the whole operation back.
            app(MetalService::class)->create([
                'symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82,
                'standards' => [$duplicate, $duplicate],
            ]);
            $this->fail('Expected a unique constraint violation.');
        } catch (QueryException) {
            // expected
        }

        $this->assertDatabaseCount('metals', 0);
        $this->assertDatabaseCount('standards', 0);
    }

    public function test_duplicate_records_become_a_409_response(): void
    {
        $standard = Standard::factory()->create();

        $exception = $this->captureQueryException(fn () => Standard::create($standard->only([
            'metal_id', 'medium', 'reference_type', 'authority', 'value', 'unit',
        ])));

        $response = app(ApiExceptionRenderer::class)->render($exception);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('A record with the same unique values already exists.', $response->getData(true)['message']);
    }

    public function test_foreign_keys_protect_referenced_metals(): void
    {
        $standard = Standard::factory()->create();

        $exception = $this->captureQueryException(
            fn () => DB::table('metals')->where('id', $standard->metal_id)->delete()
        );

        $response = app(ApiExceptionRenderer::class)->render($exception);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertModelExists($standard->metal);
    }

    public function test_seeders_load_reference_data_and_are_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Metal::count());
        $this->assertSame(19, Standard::count()); // 7 WHO water + 12 shale background

        $lead = Metal::where('symbol', 'Pb')->firstOrFail();
        $this->assertDatabaseHas('standards', ['metal_id' => $lead->id, 'authority' => 'WHO', 'unit' => 'mg/L']);
        $this->assertEquals(0.01, (float) $lead->standards()->where('medium', 'water')->value('value'));
    }

    private function captureQueryException(callable $callback): QueryException
    {
        try {
            $callback();
        } catch (QueryException $e) {
            return $e;
        }

        $this->fail('Expected a QueryException.');
    }
}
