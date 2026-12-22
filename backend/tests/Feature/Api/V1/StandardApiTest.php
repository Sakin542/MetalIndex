<?php

namespace Tests\Feature\Api\V1;

use App\Models\Metal;
use App\Models\Standard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StandardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Writes need a verified administrator; reads are public either way.
        $this->actingAsAdmin();
    }

    private function payload(Metal $metal, array $overrides = []): array
    {
        return [
            'metal_id' => $metal->id,
            'medium' => 'water',
            'reference_type' => 'guideline',
            'authority' => 'WHO',
            'value' => 0.01,
            'unit' => 'mg/L',
            'source' => 'WHO Guidelines for Drinking-water Quality',
            'effective_date' => '2022-03-21',
            ...$overrides,
        ];
    }

    public function test_standards_can_be_filtered_by_metal_and_medium(): void
    {
        $metal = Metal::factory()->create();
        Standard::factory()->for($metal)->create();
        Standard::factory()->for($metal)->background()->create();
        Standard::factory()->create();

        $this->getJson("/api/v1/standards?metal_id={$metal->id}&medium=solid")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.medium', 'solid')
            ->assertJsonPath('data.0.medium_label', 'Soil & sediment')
            ->assertJsonPath('data.0.metal.symbol', $metal->symbol);
    }

    public function test_filters_are_validated(): void
    {
        $this->getJson('/api/v1/standards?metal_id=999&medium=air&reference_type=x')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['metal_id', 'medium', 'reference_type']);
    }

    public function test_a_standard_is_created(): void
    {
        $metal = Metal::factory()->create();

        $this->postJson('/api/v1/standards', $this->payload($metal))
            ->assertCreated()
            ->assertJsonPath('data.metal_id', $metal->id)
            ->assertJsonPath('data.value', 0.01)
            ->assertJsonPath('data.effective_date', '2022-03-21');

        $this->assertDatabaseHas('standards', ['metal_id' => $metal->id, 'authority' => 'WHO', 'medium' => 'water']);
    }

    public function test_the_metal_must_exist(): void
    {
        $this->postJson('/api/v1/standards', [...$this->payload(Metal::factory()->make()), 'metal_id' => 999])
            ->assertUnprocessable()
            ->assertJsonPath('errors.metal_id.0', 'The selected metal does not exist.');
    }

    public function test_one_value_per_authority_metal_and_medium(): void
    {
        $metal = Metal::factory()->create();
        Standard::factory()->for($metal)->create(['authority' => 'WHO', 'medium' => 'water']);

        $this->postJson('/api/v1/standards', $this->payload($metal))
            ->assertUnprocessable()
            ->assertJsonPath('errors.authority.0', 'This authority already has a standard for this metal and medium.');

        // The same authority for another medium is fine.
        $this->postJson('/api/v1/standards', $this->payload($metal, ['medium' => 'solid', 'reference_type' => 'background', 'unit' => 'mg/kg', 'value' => 20]))
            ->assertCreated();
    }

    public function test_concentration_and_unit_rules_are_enforced(): void
    {
        $metal = Metal::factory()->create();

        $this->postJson('/api/v1/standards', $this->payload($metal, ['value' => 0, 'unit' => 'mg/kg']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value', 'unit']);

        $this->postJson('/api/v1/standards', $this->payload($metal, ['value' => 'abc', 'unit' => 'ppm', 'effective_date' => 'yesterday']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['value', 'unit', 'effective_date']);
    }

    public function test_update_checks_the_unit_against_the_stored_medium(): void
    {
        $standard = Standard::factory()->create(); // water, mg/L

        $this->patchJson("/api/v1/standards/{$standard->id}", ['unit' => 'mg/kg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit']);

        $this->patchJson("/api/v1/standards/{$standard->id}", ['unit' => 'ug/L', 'value' => 10])
            ->assertOk()
            ->assertJsonPath('data.unit', 'ug/L')
            ->assertJsonPath('data.unit_label', 'µg/L')
            ->assertJsonPath('data.value', 10);
    }

    public function test_a_standard_is_deleted(): void
    {
        $standard = Standard::factory()->create();

        $this->deleteJson("/api/v1/standards/{$standard->id}")->assertOk();

        $this->assertModelMissing($standard);
        $this->getJson("/api/v1/standards/{$standard->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Standard not found.');
    }
}
