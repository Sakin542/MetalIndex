<?php

namespace Tests\Feature\Database;

use App\Exceptions\ApiExceptionRenderer;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\StandardLimit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Foreign keys, unique keys and error mapping, independent of HTTP validation.
 */
class DatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_records_become_a_409_response(): void
    {
        HeavyMetal::factory()->create(['symbol' => 'Pb', 'name' => 'Lead']);

        try {
            HeavyMetal::factory()->create(['symbol' => 'Pb', 'name' => 'Other']);
            $this->fail('Expected a unique constraint violation.');
        } catch (QueryException $e) {
            $response = app(ApiExceptionRenderer::class)->render($e);
            $this->assertSame(409, $response->getStatusCode());
        }
    }

    public function test_restrict_foreign_keys_protect_referenced_rows(): void
    {
        $limit = StandardLimit::factory()->create();

        $this->expectException(QueryException::class);
        HeavyMetal::whereKey($limit->heavy_metal_id)->forceDelete();
    }

    public function test_invalid_foreign_keys_are_rejected(): void
    {
        $limit = StandardLimit::factory()->create();
        $this->assertThrows(fn () => StandardLimit::factory()->create(['heavy_metal_id' => 999999]), ValidationException::class);

        // Also past the models.
        $this->expectException(QueryException::class);
        DB::table('standard_limits')->where('id', $limit->id)->update(['heavy_metal_id' => 999999]);
    }

    public function test_a_sample_must_belong_to_the_same_project_as_its_site(): void
    {
        $site = SamplingSite::factory()->create();
        $otherProject = Project::factory()->create();

        $this->assertThrows(fn () => Sample::factory()->create(['sampling_site_id' => $site->id, 'project_id' => $otherProject->id]), ValidationException::class);

        // Also past the models: composite foreign key (project_id, sampling_site_id) -> sampling_sites (project_id, id).
        $sample = Sample::factory()->create(['sampling_site_id' => $site->id]);
        $this->expectException(QueryException::class);
        DB::table('samples')->where('id', $sample->id)->update(['project_id' => $otherProject->id]);
    }

    public function test_codes_are_unique_within_an_organization(): void
    {
        $site = SamplingSite::factory()->create(['site_code' => 'RIV-01']);

        // Same code in another organization is fine.
        SamplingSite::factory()->create(['site_code' => 'RIV-01']);

        $this->expectException(QueryException::class);
        SamplingSite::factory()->create(['site_code' => 'RIV-01', 'project_id' => $site->project_id]);
    }
}
