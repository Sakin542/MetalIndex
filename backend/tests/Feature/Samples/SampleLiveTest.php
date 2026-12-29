<?php

namespace Tests\Feature\Samples;

use App\Events\SamplesChanged;
use App\Models\Sample;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** What open pages are told, and who is told. */
class SampleLiveTest extends SampleTestCase
{
    private function live(User ...$listening): void
    {
        Event::fake([SamplesChanged::class]);
        $this->app->instance(LiveChannels::class, new class(array_map(fn (User $u) => $u->id, $listening)) extends LiveChannels
        {
            public function __construct(private readonly array $ids) {}

            protected function listening(string $prefix): array
            {
                return $this->ids;
            }
        });
    }

    /** @return list<array{array<string, mixed>, list<int>}> message and people */
    private function sent(): array
    {
        return Event::dispatched(SamplesChanged::class)->map(fn (array $args) => [$args[0]->broadcastWith(), array_map(fn ($c) => (int) substr(strrchr((string) $c, '.'), 1), $args[0]->broadcastOn())])->all();
    }

    public function test_each_change_is_one_message_without_private_data(): void
    {
        $this->live($this->manager);
        $sample = $this->add(['notes' => 'Secret', 'latitude' => 23.75, 'longitude' => 90.35, 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH']]]);
        $this->edit($sample, ['weather' => 'Rain'])->assertOk();
        $this->move($sample, 'stored')->assertOk();
        $this->ask('POST', "/samples/{$sample['id']}/containers", ['type' => 'glass_jar', 'version' => 3])->assertCreated();
        $id = $sample['id'];
        $this->assertSame([
            [['id' => $id, 'type' => 'created', 'version' => 1], [$this->manager->id]], [['id' => $id, 'type' => 'updated', 'version' => 2], [$this->manager->id]],
            [['id' => $id, 'type' => 'status', 'version' => 3], [$this->manager->id]], [['id' => $id, 'type' => 'updated', 'version' => 4], [$this->manager->id]],
        ], $this->sent());
        $this->assertSame("private-project.{$this->org->id}.{$this->project->id}.{$this->manager->id}", (string) Event::dispatched(SamplesChanged::class)[0][0]->broadcastOn()[0]);
    }

    public function test_a_failed_save_sends_nothing(): void
    {
        $sample = $this->add();
        $this->live($this->manager);
        $this->ask('POST', "{$this->path}/samples", $this->record(['collected_by' => null]))->assertUnprocessable();
        $this->move($sample, 'received')->assertConflict();
        $this->edit($sample, ['weather' => 'x', 'version' => 9])->assertConflict();
        try {
            DB::transaction(function () use ($sample) {
                Sample::query()->findOrFail($sample['id'])->update(['weather' => 'Rain']);
                throw new \RuntimeException;
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->sent());
        // The next change does not speak of it.
        $this->move($sample, 'stored')->assertOk();
        $this->assertSame([['id' => $sample['id'], 'type' => 'status', 'version' => 2]], array_column($this->sent(), 0));
    }

    public function test_a_bulk_action_is_one_message(): void
    {
        $ids = array_map(fn () => $this->add()['id'], range(1, 5));
        $this->live($this->manager);
        $this->ask('POST', '/samples/bulk', ['action' => 'store', 'ids' => $ids])->assertOk()->assertJsonPath('meta.done', 5);
        $this->assertSame([['id' => null, 'type' => 'bulk', 'version' => null]], array_column($this->sent(), 0));
    }

    public function test_only_people_who_may_see_the_sample_are_told(): void
    {
        $sample = $this->add();
        $stranger = $this->newcomer();
        $everyone = [$this->manager, $this->researcher, $this->viewer, $this->analyst, $stranger];
        $change = function (string $weather) use ($sample, $everyone) {
            $this->live(...$everyone);
            $this->by($this->manager)->edit($sample, ['weather' => $weather])->assertOk();

            return $this->sent()[0][1] ?? [];
        };
        $this->assertSame([$this->manager->id, $this->researcher->id, $this->viewer->id], $change('Rain')); // an analyst only gets what went to a laboratory
        Sample::query()->whereKey($sample['id'])->toBase()->update(['status' => 'sent_to_laboratory']);
        $this->assertContains($this->analyst->id, $change('Sun'));
        // Removed while the page is still open.
        $this->ask('DELETE', "{$this->path}/members/{$this->researcher->id}")->assertSuccessful();
        $this->assertNotContains($this->researcher->id, $change('Fog'));
        $this->viewer->forceFill(['status' => 'suspended'])->save();
        $this->assertSame([$this->manager->id, $this->analyst->id], $change('Snow'));
    }

    public function test_after_a_lost_connection_the_list_has_what_was_missed(): void
    {
        $sample = $this->add();
        $this->by($this->viewer)->ask('GET', '/samples')->assertJsonPath('data.0.version', 1);
        $this->by($this->manager)->move($sample, 'stored')->assertOk();
        $this->by($this->viewer)->ask('GET', '/samples')->assertJsonPath('data.0.version', 2)->assertJsonPath('data.0.status', 'stored');
    }
}
