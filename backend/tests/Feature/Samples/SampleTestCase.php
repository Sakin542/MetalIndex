<?php

namespace Tests\Feature\Samples;

use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\PreservationRule;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\SamplingSite;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Sampling\SamplingTestCase;

/** It is 15 June 2026, 10:00 UTC. The organization works in Asia/Dhaka (UTC+6). */
abstract class SampleTestCase extends SamplingTestCase
{
    protected SamplingSite $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 10:00', 'UTC')->setTimezone(config('app.timezone')));
        $this->timezone('Asia/Dhaka');
        $this->place = $this->site(['latitude' => 23.75, 'longitude' => 90.35]);
        $this->actAs($this->manager);
    }

    /** What a person sends for a collected sample. @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function record(array $values = []): array
    {
        return array_filter([
            'sampling_site_id' => $this->place->id, 'sample_type' => 'groundwater', 'collection_date' => '2026-06-14', 'collection_time' => '09:30', 'collected_timezone' => 'Asia/Dhaka',
            'collected_by' => $this->researcher->id, 'containers' => [['type' => 'hdpe_bottle', 'amount' => 500, 'unit' => 'mL']], ...$values,
        ], fn ($value) => $value !== null);
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function add(array $values = []): array
    {
        return $this->ask('POST', "{$this->path}/samples", $this->record($values))->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>  $sample  @param  array<string, mixed>  $values */
    protected function edit(array $sample, array $values): TestResponse
    {
        return $this->ask('PUT', "/samples/{$sample['id']}", [...$values, 'version' => $values['version'] ?? Sample::query()->withTrashed()->findOrFail($sample['id'])->version]);
    }

    /** @param  array<string, mixed>  $sample */
    protected function move(array $sample, string $status, ?string $reason = null, ?int $version = null): TestResponse
    {
        return $this->ask('PUT', "/samples/{$sample['id']}/status", ['status' => $status, 'reason' => $reason, 'version' => $version ?? Sample::query()->findOrFail($sample['id'])->version]);
    }

    /** As in a new request: nothing is remembered. */
    protected function fresh(): void
    {
        $this->app->forgetScopedInstances();
        $this->useOrganization($this->org);
    }

    protected function inLaboratory(User ...$people): Laboratory
    {
        $laboratory = Laboratory::factory()->create();
        array_map(fn (User $u) => LaboratoryMember::query()->create(['laboratory_id' => $laboratory->id, 'user_id' => $u->id]), $people);

        return $laboratory;
    }

    /** A transfer that was sent, as its rows say it. */
    protected function sentTo(Laboratory $laboratory, int $sample): SampleTransfer
    {
        $sample = Sample::query()->with('containers')->findOrFail($sample);
        $transfer = SampleTransfer::query()->create(['project_id' => $sample->project_id, 'number' => 'T-'.(SampleTransfer::query()->count() + 1), 'type' => 'laboratory', 'state' => 'sent', 'transferred_by' => $this->researcher->id, 'to_laboratory_id' => $laboratory->id, 'from_location' => 'Field', 'sent_at' => now()]);
        $sample->containers->each(fn ($c) => $transfer->items()->create(['sample_container_id' => $c->id]));

        return $transfer;
    }

    protected function rule(array $values = []): PreservationRule
    {
        return PreservationRule::factory()->create($values);
    }

    protected function by(User $user): static
    {
        $this->actAs($user);

        return $this;
    }
}
