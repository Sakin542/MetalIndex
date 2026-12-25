<?php

namespace Tests\Feature\Research;

use App\Enums\UserRole;
use App\Models;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\HeavyMetalSeeder;
use Database\Seeders\PollutionIndexSeeder;
use Database\Seeders\ReferenceStandardSeeder;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Organizations\OrganizationTestCase;

abstract class ResearchTestCase extends OrganizationTestCase
{
    protected bool $sendsOrganization = false;

    protected Project $project;

    protected User $manager;

    protected User $researcher;

    protected User $analyst;

    protected User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useOrganization(null);
        $this->seed([HeavyMetalSeeder::class, ReferenceStandardSeeder::class, PollutionIndexSeeder::class]);
        $this->useOrganization($this->org);

        $this->project = Project::factory()->create(['name' => 'River study']);
        foreach (['manager' => UserRole::ProjectManager, 'researcher' => UserRole::Researcher, 'analyst' => UserRole::LabAnalyst, 'viewer' => UserRole::Viewer] as $role => $platform) {
            $this->{$role} = $this->user($platform);
            $this->member(user: $this->{$role});
            $this->project->members()->attach($this->{$role}->id, ['member_role' => $role]);
        }
    }

    /** One request to the API, inside organization A unless told otherwise. */
    protected function ask(string $method, string $path, array $data = [], ?int $organization = null): TestResponse
    {
        return $this->json($method, self::API.$path, $data, ['X-Organization-Id' => $organization ?? $this->org->id]);
    }

    protected function site(array $attributes = []): Models\SamplingSite
    {
        return Models\SamplingSite::factory()->create(['project_id' => $this->project->id, ...$attributes]);
    }

    protected function sample(array $attributes = []): Models\Sample
    {
        return Models\Sample::factory()->create(['project_id' => $this->project->id, 'sampling_site_id' => fn () => $this->site()->id, 'sample_type' => 'surface_water', ...$attributes]);
    }

    /** @param  array<string, float|null>  $values  metal symbol => value */
    protected function results(Models\Sample $sample, array $values, string $unit = 'mg/L', array $attributes = []): void
    {
        foreach ($values as $symbol => $value) {
            Models\Measurement::factory()->create([
                'sample_id' => $sample->id, 'heavy_metal_id' => HeavyMetal::query()->where('symbol', $symbol)->value('id'), 'measured_value' => $value, 'value_qualifier' => null,
                'unit' => $unit, 'detection_limit' => null, 'measurement_status' => 'completed', 'validation_status' => 'approved', ...$attributes,
            ]);
        }
    }
}
