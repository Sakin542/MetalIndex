<?php

namespace Tests\Feature\Api\V1;

use App\Models\Metal;
use App\Models\Standard;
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

    private function lead(): array
    {
        return ['symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82, 'atomic_weight' => 207.2];
    }

    // ---- list & show ---------------------------------------------------

    public function test_metals_are_listed_with_pagination_meta(): void
    {
        Metal::factory()->count(3)->create();

        $this->getJson('/api/v1/metals?per_page=2')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure([
                'data' => [['id', 'symbol', 'name', 'atomic_number', 'atomic_weight', 'standards_count']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to'],
                'links' => ['first', 'last', 'prev', 'next'],
            ]);
    }

    public function test_metals_can_be_searched_by_symbol_or_name(): void
    {
        Metal::factory()->create($this->lead());
        Metal::factory()->create(['symbol' => 'Cd', 'name' => 'Cadmium', 'atomic_number' => 48]);

        $this->getJson('/api/v1/metals?search=lea')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.symbol', 'Pb');
    }

    public function test_list_query_parameters_are_validated(): void
    {
        $this->getJson('/api/v1/metals?per_page=1000&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'page']);
    }

    public function test_a_metal_is_shown_with_its_standards(): void
    {
        $standard = Standard::factory()->create();

        $this->getJson("/api/v1/metals/{$standard->metal_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $standard->metal_id)
            ->assertJsonPath('data.standards.0.id', $standard->id)
            ->assertJsonPath('data.standards.0.unit', 'mg/L');
    }

    // ---- create --------------------------------------------------------

    public function test_a_metal_is_created_and_its_symbol_normalised(): void
    {
        $this->postJson('/api/v1/metals', [...$this->lead(), 'symbol' => 'PB'])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Metal created successfully')
            ->assertJsonPath('data.symbol', 'Pb')
            ->assertJsonPath('data.atomic_weight', 207.2);

        $this->assertDatabaseHas('metals', ['symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82]);
    }

    public function test_a_metal_can_be_created_together_with_its_standards(): void
    {
        $this->postJson('/api/v1/metals', [...$this->lead(), 'standards' => [
            ['medium' => 'water', 'reference_type' => 'guideline', 'authority' => 'WHO', 'value' => 0.01, 'unit' => 'mg/L', 'effective_date' => '2022-03-21'],
            ['medium' => 'solid', 'reference_type' => 'background', 'authority' => 'Turekian & Wedepohl (1961)', 'value' => 20, 'unit' => 'mg/kg'],
        ]])
            ->assertCreated()
            ->assertJsonCount(2, 'data.standards');

        $this->assertDatabaseCount('standards', 2);
    }

    public function test_required_fields_are_reported_in_the_standard_error_format(): void
    {
        $this->postJson('/api/v1/metals', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed')
            ->assertJsonPath('errors.symbol.0', 'The symbol field is required.')
            ->assertJsonValidationErrors(['symbol', 'name', 'atomic_number']);
    }

    public function test_field_formats_are_validated(): void
    {
        $this->postJson('/api/v1/metals', [
            'symbol' => 'Lead1',
            'name' => 'L',
            'atomic_number' => 200,
            'atomic_weight' => 'heavy',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['symbol', 'name', 'atomic_number', 'atomic_weight']);
    }

    public function test_symbol_name_and_atomic_number_must_be_unique(): void
    {
        Metal::factory()->create($this->lead());

        $this->postJson('/api/v1/metals', [...$this->lead(), 'symbol' => 'pb'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.symbol.0', 'A metal with this symbol already exists.')
            ->assertJsonValidationErrors(['symbol', 'name', 'atomic_number']);
    }

    public function test_nested_standards_are_validated(): void
    {
        $response = $this->postJson('/api/v1/metals', [...$this->lead(), 'standards' => [
            ['medium' => 'water', 'reference_type' => 'guideline', 'authority' => 'WHO', 'value' => -1, 'unit' => 'mg/kg', 'effective_date' => '2999-01-01'],
            ['medium' => 'air', 'reference_type' => 'limit', 'authority' => '', 'value' => '1e-3', 'unit' => 'ppm', 'effective_date' => '21/03/2022'],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'standards.0.value', 'standards.0.unit', 'standards.0.effective_date',
                'standards.1.medium', 'standards.1.reference_type', 'standards.1.authority',
                'standards.1.value', 'standards.1.unit', 'standards.1.effective_date',
            ]);

        // Error keys contain dots, so read them directly rather than via a JSON path.
        $this->assertSame(
            'The unit mg/kg is not valid for Water standards. Use one of: mg/L, ug/L.',
            $response->json('errors')['standards.0.unit'][0],
        );
        $this->assertDatabaseCount('metals', 0);
    }

    public function test_duplicate_standards_in_one_request_are_rejected(): void
    {
        $standard = ['medium' => 'water', 'reference_type' => 'guideline', 'authority' => 'WHO', 'value' => 0.01, 'unit' => 'mg/L'];

        $this->postJson('/api/v1/metals', [...$this->lead(), 'standards' => [$standard, [...$standard, 'authority' => 'who']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['standards.1.authority']);

        $this->assertDatabaseCount('metals', 0);
    }

    // ---- update --------------------------------------------------------

    public function test_a_metal_can_be_partially_updated(): void
    {
        $metal = Metal::factory()->create($this->lead());

        $this->patchJson("/api/v1/metals/{$metal->id}", ['name' => 'Plumbum', 'symbol' => 'Pb'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Plumbum')
            ->assertJsonPath('data.atomic_number', 82);
    }

    public function test_update_rejects_values_used_by_another_metal(): void
    {
        Metal::factory()->create($this->lead());
        $cadmium = Metal::factory()->create(['symbol' => 'Cd', 'name' => 'Cadmium', 'atomic_number' => 48]);

        $this->putJson("/api/v1/metals/{$cadmium->id}", ['symbol' => 'Pb'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['symbol']);
    }

    // ---- delete --------------------------------------------------------

    public function test_a_metal_without_standards_can_be_deleted(): void
    {
        $metal = Metal::factory()->create();

        $this->deleteJson("/api/v1/metals/{$metal->id}")
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => 'Metal deleted successfully']);

        $this->assertModelMissing($metal);
    }

    public function test_a_metal_referenced_by_standards_cannot_be_deleted(): void
    {
        $standard = Standard::factory()->create();

        $this->deleteJson("/api/v1/metals/{$standard->metal_id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertModelExists($standard->metal);
    }
}
