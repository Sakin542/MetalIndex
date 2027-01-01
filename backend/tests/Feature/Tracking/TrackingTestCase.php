<?php

namespace Tests\Feature\Tracking;

use App\Events\TrackingChanged;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SamplingSite;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Samples\SampleTestCase;

abstract class TrackingTestCase extends SampleTestCase
{
    /** A sample with this many bottles, as the API made it. @return list<int> IDs of the containers */
    protected function bottles(int $count = 1, array $values = []): array
    {
        $sample = $this->by($this->manager)->add(['containers' => array_fill(0, $count, ['type' => 'hdpe_bottle']), ...$values]);

        return array_column($sample['containers'], 'id');
    }

    protected function code(int $container): TrackingCode
    {
        return TrackingCode::query()->where('active_container_id', $container)->firstOrFail();
    }

    protected function box1(int $container): SampleContainer
    {
        return SampleContainer::query()->withTrashed()->findOrFail($container);
    }

    protected function scan(string $text): TestResponse
    {
        return $this->ask('GET', '/scan/'.rawurlencode($text));
    }

    /** @param  array<string, mixed>  $values */
    protected function custody(int $container, string $type, array $values = []): TestResponse
    {
        return $this->ask('POST', "/containers/{$container}/custody-events", ['type' => $type, 'request_key' => (string) Str::uuid(), ...$values]);
    }

    /** @param  array<string, mixed>  $values */
    protected function labels(array $values = []): TestResponse
    {
        return $this->ask('POST', "{$this->path}/labels", ['size' => 'small', 'symbols' => 'qr', 'fields' => ['container'], 'request_key' => (string) Str::uuid(), ...$values]);
    }

    /** @param  array<string, mixed>  $values */
    protected function preprint(int $count, array $values = []): TestResponse
    {
        return $this->ask('POST', "{$this->path}/label-batches", ['size' => 'small', 'symbols' => 'qr', 'fields' => [], 'count' => $count, 'request_key' => (string) Str::uuid(), ...$values]);
    }

    /** The analyst works in a laboratory that received it. */
    protected function atLaboratory(int $container): void
    {
        $laboratory = $this->inLaboratory($this->analyst);
        $this->sentTo($laboratory, $this->box1($container)->sample_id);
        SampleContainer::query()->whereKey($container)->toBase()->update(['custody_state' => 'received', 'laboratory_id' => $laboratory->id, 'holder_id' => $this->analyst->id]);
    }

    /** A container of another organization. */
    protected function foreignContainer(): int
    {
        $other = Organization::factory()->create();
        $boss = $this->member(organization: $other)->user;

        return $this->inOrganization($other->id, function () use ($boss) {
            $project = Project::factory()->create(['project_manager_id' => $boss->id]);
            $site = SamplingSite::factory()->for($project)->create();
            $sample = Sample::factory()->create(['project_id' => $project->id, 'sampling_site_id' => $site->id, 'collected_by' => $boss->id]);
            return $sample->containers()->create(['number' => 1, 'type' => 'hdpe_bottle'])->id;
        });
    }

    protected function foreignCode(int $container): string
    {
        return $this->inOrganization(DB::table('sample_containers')->where('id', $container)->value('organization_id'), fn () => $this->code($container)->code);
    }

    /** People with an open page of the project. */
    protected function live(User ...$listening): void
    {
        $this->liveIn('project', ...$listening);
    }

    /** "custody": an open page of a laboratory, a transfer or storage. */
    protected function liveIn(string $kind, User ...$listening): void
    {
        Event::fake([TrackingChanged::class]);
        $this->app->instance(LiveChannels::class, new class($kind, array_map(fn (User $u) => $u->id, $listening)) extends LiveChannels
        {
            public function __construct(private readonly string $kind, private readonly array $ids) {}

            protected function listening(string $prefix): array
            {
                return str_starts_with($prefix, $this->kind) ? $this->ids : [];
            }
        });
    }

    /** @return list<array{array<string, mixed>, list<int>}> message and people */
    protected function sent(): array
    {
        return Event::dispatched(TrackingChanged::class)->map(fn (array $args) => [$args[0]->broadcastWith(), array_map(fn ($c) => (int) substr(strrchr((string) $c, '.'), 1), $args[0]->broadcastOn())])->all();
    }
}
