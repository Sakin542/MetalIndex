<?php

namespace Tests\Feature\Api\V1;

use App\Enums\EnvironmentalMedium;
use App\Enums\StandardType;
use App\Models\HeavyMetal;
use App\Models\Standard;
use App\Models\StandardLimit;
use Database\Seeders\HeavyMetalSeeder;
use Database\Seeders\ReferenceStandardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StandardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_standards_are_listed_with_their_limits(): void
    {
        $this->seed([HeavyMetalSeeder::class, ReferenceStandardSeeder::class]);

        $this->getJson('/api/v1/standards')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonStructure(['data' => [['id', 'name', 'issuing_authority', 'standard_type', 'reference_document', 'limits_count', 'limits']]])
            ->assertJsonPath('data.1.name', 'WHO Guidelines for Drinking-water Quality')
            ->assertJsonPath('data.1.limits_count', 7);
    }

    public function test_limits_keep_the_published_value_and_unit(): void
    {
        $this->seed([HeavyMetalSeeder::class, ReferenceStandardSeeder::class]);
        $lead = HeavyMetal::where('symbol', 'Pb')->firstOrFail();

        $response = $this->getJson("/api/v1/standards?metal_id={$lead->id}&medium=water")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data.0.limits');

        $limit = $response->json('data.0.limits.0');
        $this->assertSame('0.0100000000', $limit['limit_value'], 'Decimal string, no float rounding');
        $this->assertSame('mg/L', $limit['unit']);
        $this->assertSame('Pb', $limit['metal']['symbol']);
    }

    public function test_standards_can_be_filtered_by_type(): void
    {
        $this->seed([HeavyMetalSeeder::class, ReferenceStandardSeeder::class]);

        $this->getJson('/api/v1/standards?standard_type=geochemical_background')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.limits_count', 12);
    }

    public function test_filters_are_validated(): void
    {
        $this->getJson('/api/v1/standards?standard_type=bogus&medium=lava&metal_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['standard_type', 'medium', 'metal_id']);
    }

    public function test_a_standard_is_shown(): void
    {
        $standard = Standard::factory()->create(['standard_type' => StandardType::SoilQuality]);
        StandardLimit::factory()->count(2)->create(['standard_id' => $standard->id, 'environmental_medium' => EnvironmentalMedium::Soil, 'unit' => 'mg/kg']);

        $this->getJson("/api/v1/standards/{$standard->id}")
            ->assertOk()
            ->assertJsonPath('data.standard_type', 'soil_quality')
            ->assertJsonCount(2, 'data.limits')
            ->assertJsonPath('data.limits.0.environmental_medium', 'soil');
    }

    public function test_standards_are_read_only_for_now(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/v1/standards', [])->assertStatus(405);
    }
}
