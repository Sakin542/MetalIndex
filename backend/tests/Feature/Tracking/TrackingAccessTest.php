<?php

namespace Tests\Feature\Tracking;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;

/** Every address of the tracking, asked by everybody who should not get in. */
class TrackingAccessTest extends TrackingTestCase
{
    /** Method and address => [answer to a manager, a researcher of the project, a viewer]. ResearchApiIsolationTest reads the keys. */
    public const ENDPOINTS = [
        'GET scan/{}' => [200, 200, 200], 'GET samples/{}/timeline' => [200, 200, 200], 'GET samples/{}/timeline/export' => [200, 403, 403],
        'GET projects/{}/containers' => [200, 200, 200], 'GET projects/{}/tracking-board' => [200, 200, 200], 'GET projects/{}/tracking-options' => [200, 200, 200],
        'GET containers/{}' => [200, 200, 200], 'GET containers/{}/codes' => [200, 200, 200], 'POST containers/{}/codes' => [200, 403, 403], 'GET codes/{}/image' => [200, 200, 403],
        'GET containers/{}/custody-events' => [200, 200, 200], 'POST containers/{}/custody-events' => [201, 201, 403], 'POST custody-events/batch' => [200, 200, 200], 'POST custody-events/{}/correct' => [201, 403, 403], 'GET custody-events/{}/photo' => [404, 404, 404],
        'GET projects/{}/labels' => [200, 200, 403], 'POST projects/{}/labels/check' => [200, 200, 403], 'GET projects/{}/labels/test-page' => [200, 200, 403], 'POST projects/{}/labels' => [202, 202, 403],
        'GET projects/{}/label-batches' => [200, 200, 403], 'POST projects/{}/label-batches' => [202, 403, 403], 'GET label-batches/{}' => [200, 200, 403], 'GET label-batches/{}/file' => [200, 200, 403], 'POST label-batches/{}/reprint' => [202, 202, 403],
        'GET projects/{}/check-lists' => [200, 200, 200], 'POST projects/{}/check-lists' => [201, 201, 403], 'GET check-lists/{}' => [200, 200, 200], 'POST check-lists/{}/scans' => [200, 200, 403], 'DELETE check-lists/{}/items/{}' => [200, 200, 403], 'POST check-lists/{}/close' => [200, 200, 403],
        // Last, because the other addresses use the first code.
        'POST codes/{}/replace' => [200, 403, 403],
    ];

    /** @return array{array<string, int>, array<string, mixed>} status and what the batch said */
    private function tries(User $who): array
    {
        [$a, $b] = $this->by($this->manager)->bottles(2);
        $code = $this->code($a);
        $free = $this->preprint(2)->json('data.id');
        $unused = \App\Models\TrackingCode::query()->where('status', 'unused')->latest('id')->firstOrFail()->code;
        $batch = $this->labels(['container_ids' => [$a, $b]])->json('data.id');
        $event = $this->custody($b, 'checked')->json('data.event.id');
        $key = fn () => (string) Str::uuid();
        $list = $this->ask('POST', "{$this->path}/check-lists", ['kind' => 'check', 'name' => 'x', 'expected' => ['container_ids' => [$a]], 'request_key' => $key()])->json('data.id');
        $this->ask('POST', "/check-lists/{$list}/scans", ['code' => $code->code]);
        $label = ['size' => 'small', 'symbols' => 'qr', 'fields' => []];
        $sample = $this->box1($a)->sample_id;
        $p = $this->path;
        $ask = [
            'GET scan/{}' => ["/scan/{$code->code}"], 'GET samples/{}/timeline' => ["/samples/{$sample}/timeline"], 'GET samples/{}/timeline/export' => ["/samples/{$sample}/timeline/export?format=csv"],
            'GET projects/{}/containers' => ["{$p}/containers"], 'GET projects/{}/tracking-board' => ["{$p}/tracking-board"], 'GET projects/{}/tracking-options' => ["{$p}/tracking-options"],
            'GET containers/{}' => ["/containers/{$a}"], 'GET containers/{}/codes' => ["/containers/{$a}/codes"], 'POST containers/{}/codes' => ["/containers/{$a}/codes", ['code' => $unused, 'reason' => 'Bottle came with it']], 'GET codes/{}/image' => ["/codes/{$code->id}/image?symbol=qr&format=svg"],
            'GET containers/{}/custody-events' => ["/containers/{$a}/custody-events"], 'POST containers/{}/custody-events' => ["/containers/{$a}/custody-events", ['type' => 'checked', 'request_key' => $key()]],
            'POST custody-events/batch' => ['/custody-events/batch', ['type' => 'checked', 'request_key' => $key(), 'items' => [['container_id' => $a, 'holder_seen' => null]]]],
            'POST custody-events/{}/correct' => ["/custody-events/{$event}/correct", ['note' => 'x', 'request_key' => $key()]], 'GET custody-events/{}/photo' => ["/custody-events/{$event}/photo"],
            'GET projects/{}/labels' => ["{$p}/labels"], 'POST projects/{}/labels/check' => ["{$p}/labels/check", [...$label, 'container_ids' => [$a]]], 'GET projects/{}/labels/test-page' => ["{$p}/labels/test-page?size=small&symbols=qr"], 'POST projects/{}/labels' => ["{$p}/labels", [...$label, 'container_ids' => [$a], 'request_key' => $key()]],
            'GET projects/{}/label-batches' => ["{$p}/label-batches"], 'POST projects/{}/label-batches' => ["{$p}/label-batches", [...$label, 'count' => 1, 'request_key' => $key()]],
            'GET label-batches/{}' => ["/label-batches/{$batch}"], 'GET label-batches/{}/file' => ["/label-batches/{$batch}/file"], 'POST label-batches/{}/reprint' => ["/label-batches/{$free}/reprint", ['request_key' => $key()]],
            'GET projects/{}/check-lists' => ["{$p}/check-lists"], 'POST projects/{}/check-lists' => ["{$p}/check-lists", ['kind' => 'batch', 'name' => 'y', 'request_key' => $key()]], 'GET check-lists/{}' => ["/check-lists/{$list}"],
            'POST check-lists/{}/scans' => ["/check-lists/{$list}/scans", ['code' => $this->code($b)->code]], 'DELETE check-lists/{}/items/{}' => ["/check-lists/{$list}/items/{$a}"], 'POST check-lists/{}/close' => ["/check-lists/{$list}/close"],
            'POST codes/{}/replace' => ["/codes/{$this->code($b)->id}/replace", ['reason' => 'Torn']],
        ];
        $this->assertSame(array_keys(self::ENDPOINTS), array_keys($ask));
        $this->by($who);
        $said = null;
        $status = [];
        foreach ($ask as $name => $call) {
            $answer = $this->ask(strtok($name, ' '), $call[0], $call[1] ?? []);
            $status[$name] = $answer->getStatusCode();
            $name === 'POST custody-events/batch' && $said = json_decode((string) $answer->getContent(), true)['data'][0] ?? null;
        }

        return [$status, $said];
    }

    public function test_each_role_gets_what_it_may(): void
    {
        foreach ([$this->manager, $this->researcher, $this->viewer] as $i => $who) {
            [$status, $said] = $this->tries($who);
            $this->assertSame(array_map(fn (array $s) => $s[$i], self::ENDPOINTS), $status, ['manager', 'researcher', 'viewer'][$i]);
            $this->assertSame($who !== $this->viewer, $said['ok']);
        }
    }

    public function test_people_outside_the_project_or_the_organization_find_nothing(): void
    {
        $other = Organization::factory()->create();
        $boss = $this->member(organization: $other)->user;
        [$status, $said] = $this->tries($this->newcomer());
        $this->assertSame(['POST custody-events/batch' => 200], array_diff($status, [404]));
        $this->assertSame([false, 'sample_not_found'], [$said['ok'], $said['code']]);
        $this->assertSame([404], array_values(array_unique($this->tries($boss)[0]))); // not in this organization
        // Also when the browser says that it works in the other organization.
        $id = $this->by($this->manager)->bottles()[0];
        $code = $this->code($id)->code;
        $this->actAs($boss);
        $this->ask('GET', "/scan/{$code}", organization: $other->id)->assertNotFound()->assertJsonPath('message', 'Sample not found.');
        $this->ask('GET', "/containers/{$id}", organization: $other->id)->assertNotFound();
        $this->ask('GET', "{$this->path}/tracking-board", organization: $other->id)->assertNotFound();
    }
}
