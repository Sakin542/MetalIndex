<?php

namespace Tests\Feature\Api\V1;

use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\StandardLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetalApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Writes need a verified administrator; reads are public either way.
        $this->actingAsAdmin();
    }

    /** @return array<string, mixed> */
    private function lead(): array
    {
        return ['symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82, 'atomic_mass' => 207.2];
    }

    public function test_metals_are_listed_with_pagination_meta(): void
    {
        HeavyMetal::factory()->count(3)->create();

        $this->getJson('/api/v1/metals?per_page=2')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure([
                'data' => [['id', 'symbol', 'name', 'atomic_number', 'atomic_mass', 'chemical_group', 'is_active', 'standard_limits_count']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to'],
                'links' => ['first', 'last', 'prev', 'next'],
            ]);
    }

    public function test_metals_can_be_searched_and_filtered(): void
    {
        HeavyMetal::factory()->create($this->lead());
        HeavyMetal::factory()->create(['symbol' => 'Cd', 'name' => 'Cadmium', 'atomic_number' => 48, 'is_active' => false]);

        $this->getJson('/api/v1/metals?search=lea')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.symbol', 'Pb');
        $this->getJson('/api/v1/metals?is_active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.symbol', 'Cd');
    }

    public function test_list_query_parameters_are_validated(): void
    {
        $this->getJson('/api/v1/metals?per_page=1000&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'page']);
    }

    public function test_a_metal_is_shown_with_its_standard_limits(): void
    {
        $limit = StandardLimit::factory()->create();

        $this->getJson("/api/v1/metals/{$limit->heavy_metal_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $limit->heavy_metal_id)
            ->assertJsonCount(1, 'data.standard_limits')
            ->assertJsonPath('data.standard_limits.0.standard.id', $limit->standard_id)
            ->assertJsonPath('data.standard_limits.0.standard.standard_type', $limit->standard->standard_type->value)
            ->assertJsonPath('data.standard_limits.0.unit', 'mg/L');
    }

    public function test_a_missing_metal_is_a_404(): void
    {
        $this->getJson('/api/v1/metals/999999')->assertNotFound()->assertJsonPath('message', 'Heavy Metal not found.');
    }

    public function test_a_metal_is_created_with_its_symbol_normalised(): void
    {
        $this->postJson('/api/v1/metals', [...$this->lead(), 'symbol' => 'PB', 'chemical_group' => 'Post-transition metal'])
            ->assertCreated()
            ->assertJsonPath('data.symbol', 'Pb')
            ->assertJsonPath('data.atomic_mass', '207.2000')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('heavy_metals', ['symbol' => 'Pb', 'chemical_group' => 'Post-transition metal']);
    }

    public function test_required_fields_and_formats_are_validated(): void
    {
        $this->postJson('/api/v1/metals', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validation failed')
            ->assertJsonValidationErrors(['symbol', 'name']);

        $this->postJson('/api/v1/metals', ['symbol' => 'P1', 'name' => 'X', 'atomic_number' => 200, 'atomic_mass' => -1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['symbol', 'name', 'atomic_number', 'atomic_mass']);
    }

    public function test_symbol_name_and_atomic_number_must_be_unique(): void
    {
        HeavyMetal::factory()->create($this->lead());

        $this->postJson('/api/v1/metals', [...$this->lead(), 'symbol' => 'pb'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.symbol.0', 'A metal with this symbol already exists.')
            ->assertJsonValidationErrors(['name', 'atomic_number']);
    }

    public function test_a_metal_can_be_partially_updated(): void
    {
        $metal = HeavyMetal::factory()->create($this->lead());

        $this->patchJson("/api/v1/metals/{$metal->id}", ['name' => 'Plumbum', 'symbol' => 'Pb', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'Plumbum')
            ->assertJsonPath('data.atomic_number', 82)
            ->assertJsonPath('data.is_active', false);
    }

    public function test_an_unreferenced_metal_can_be_deleted(): void
    {
        $metal = HeavyMetal::factory()->create();

        $this->deleteJson("/api/v1/metals/{$metal->id}")->assertOk();
        $this->assertModelMissing($metal);
    }

    public function test_a_metal_referenced_by_standard_limits_cannot_be_deleted(): void
    {
        $limit = StandardLimit::factory()->create();

        $this->deleteJson("/api/v1/metals/{$limit->heavy_metal_id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('heavy_metals', ['id' => $limit->heavy_metal_id]);
    }

    public function test_a_metal_referenced_by_measurements_cannot_be_deleted(): void
    {
        $measurement = Measurement::factory()->create();

        $this->deleteJson("/api/v1/metals/{$measurement->heavy_metal_id}")->assertStatus(409);
        $this->assertDatabaseHas('heavy_metals', ['id' => $measurement->heavy_metal_id]);
    }
}
