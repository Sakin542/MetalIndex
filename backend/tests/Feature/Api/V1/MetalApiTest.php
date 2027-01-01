<?php

namespace Tests\Feature\Api\V1;

use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\StandardLimit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Metals\MetalPayload;
use Tests\TestCase;

class MetalApiTest extends TestCase
{
    use MetalPayload, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Writes need a verified administrator; reads are public either way.
        $this->actingAsAdmin();
    }

    /** @return array<string, mixed> */
    private function lead(array $values = []): array
    {
        return self::antimony(['symbol' => 'Pb', 'name' => 'Lead', 'name_bn' => null, 'type' => 'metal', 'atomic_number' => 82, 'values' => [self::value('atomic_weight', '207.2')], ...$values]);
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
                'data' => [['id', 'symbol', 'name', 'atomic_number', 'atomic_mass', 'chemical_group', 'is_active', 'standard_limits_count', 'values', 'missing', 'type_label', 'is_form']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to'],
                'links' => ['first', 'last', 'prev', 'next'],
            ]);
    }

    public function test_metals_can_be_searched_and_filtered(): void
    {
        HeavyMetal::factory()->create(['symbol' => 'Pb', 'name' => 'Lead', 'name_bn' => 'সীসা', 'atomic_number' => 82, 'cas_number' => '7439-92-1']);
        HeavyMetal::factory()->create(['symbol' => 'Cd', 'name' => 'Cadmium', 'atomic_number' => 48, 'is_active' => false]);

        foreach (['search=lea', 'search=pb', 'search=7439', 'search='.urlencode('সীসা'), 'state=active'] as $query) {
            $this->getJson("/api/v1/metals?{$query}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.symbol', 'Pb');
        }
        $this->getJson('/api/v1/metals?is_active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.symbol', 'Cd');
    }

    public function test_list_query_parameters_are_validated(): void
    {
        $this->getJson('/api/v1/metals?per_page=1000&page=0&type=gas&missing=colour')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page', 'page', 'type', 'missing']);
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
        $this->postJson('/api/v1/metals', $this->lead(['symbol' => 'PB', 'chemical_group' => 'Post-transition metal']))
            ->assertCreated()
            ->assertJsonPath('data.symbol', 'Pb')
            ->assertJsonPath('data.atomic_mass', '207.2000')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('heavy_metals', ['symbol' => 'Pb', 'chemical_group' => 'Post-transition metal', 'organization_id' => null]);
    }

    public function test_required_fields_and_formats_are_validated(): void
    {
        $this->postJson('/api/v1/metals', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validation failed')
            ->assertJsonValidationErrors(['symbol', 'name', 'type', 'atomic_number', 'default_units', 'values', 'reason']);

        $this->postJson('/api/v1/metals', $this->lead(['symbol' => '1P', 'name' => 'X', 'atomic_number' => 200]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['symbol', 'name', 'atomic_number']);

        // A standard metal has a source for every value.
        $this->postJson('/api/v1/metals', $this->lead(['values' => [['field' => 'atomic_weight', 'value' => '207.2']]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.0.source_name', 'values.0.source_url']);
    }

    public function test_symbol_name_and_atomic_number_must_be_unique(): void
    {
        $id = $this->postJson('/api/v1/metals', $this->lead())->assertCreated()->json('data.id');

        $this->postJson('/api/v1/metals', $this->lead(['symbol' => 'pb']))
            ->assertConflict()
            ->assertJsonPath('code', 'metal_exists')
            ->assertJsonPath('data.matches.0.id', $id)
            ->assertJsonPath('data.matches.0.same', ['symbol', 'name', 'atomic number']);
    }

    public function test_a_change_keeps_what_it_was_and_who_said_why(): void
    {
        $id = $this->postJson('/api/v1/metals', $this->lead())->assertCreated()->json('data.id');

        $this->putJson("/api/v1/metals/{$id}", $this->lead(['version' => 1, 'values' => [self::value('atomic_weight', '207.20')], 'reason' => 'New table']))->assertOk()->assertJsonPath('data.version', 2);
        $this->putJson("/api/v1/metals/{$id}", $this->lead(['version' => 1, 'name' => 'Plumbum']))->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->getJson("/api/v1/metals/{$id}/history")->assertOk()
            ->assertJsonPath('data.0.reason', 'New table')
            ->assertJsonPath('data.0.changes.0.old.value', '207.2')
            ->assertJsonPath('data.0.changes.0.new.value', '207.20');
    }

    public function test_a_standard_metal_is_archived_but_never_deleted(): void
    {
        foreach ([HeavyMetal::factory()->create()->id, StandardLimit::factory()->create()->heavy_metal_id, Measurement::factory()->create(['heavy_metal_id' => HeavyMetal::factory()->create()->id])->heavy_metal_id] as $id) {
            $this->deleteJson("/api/v1/metals/{$id}")->assertConflict()->assertJsonPath('code', 'standard_metal');
            $this->postJson("/api/v1/metals/{$id}/archive", ['version' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
            $this->postJson("/api/v1/metals/{$id}/archive", ['version' => 1, 'reason' => 'Not used'])->assertOk()->assertJsonPath('data.is_active', false);
            $this->postJson("/api/v1/metals/{$id}/restore", ['version' => 2, 'reason' => 'Used again'])->assertOk()->assertJsonPath('data.is_active', true);
            $this->assertDatabaseHas('heavy_metals', ['id' => $id, 'deleted_at' => null]);
        }
    }
}
