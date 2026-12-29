<?php

namespace Tests\Feature\Tracking;

use App\Models\CheckListItem;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class CheckListTest extends TrackingTestCase
{
    /** @param  array<string, mixed>  $values */
    private function start(array $values = []): TestResponse
    {
        return $this->ask('POST', "{$this->path}/check-lists", ['kind' => 'check', 'name' => 'Fridge 2', 'request_key' => (string) Str::uuid(), ...$values]);
    }

    private function add1(int $list, int $container): TestResponse
    {
        return $this->ask('POST', "/check-lists/{$list}/scans", ['code' => $this->code($container)->code]);
    }

    public function test_two_people_scan_into_one_list(): void
    {
        [$a, $b, $c, $d] = $this->bottles(4);
        $list = $this->start(['expected' => ['container_ids' => [$a, $b, $c]]])->assertCreated()->assertJsonPath('data.counts', ['expected' => 3, 'found' => 0, 'missing' => 3, 'unexpected' => 0])->json('data.id');
        $this->by($this->researcher)->add1($list, $a)->assertOk()->assertJsonPath('data.result', 'found');
        $this->by($this->manager)->add1($list, $b)->assertJsonPath('data.list.counts.found', 2); // sees the scan of the other
        $this->add1($list, $a)->assertJsonPath('data.result', 'repeat')->assertJsonPath('data.list.counts.found', 2);
        $this->add1($list, $d)->assertJsonPath('data.result', 'unexpected')->assertJsonPath('data.list.counts', ['expected' => 3, 'found' => 2, 'missing' => 1, 'unexpected' => 1]);
        $items = collect($this->by($this->viewer)->ask('GET', "/check-lists/{$list}")->assertOk()->assertJsonPath('data.can.scan', false)->json('data.items'))->keyBy('container_id');
        $this->assertSame($this->researcher->name, $items[$a]['found_by']);
        $this->assertNull($items[$c]['found_at']);
        $this->add1($list, $c)->assertForbidden();
    }

    public function test_a_container_is_on_a_list_once(): void
    {
        $id = $this->bottles()[0];
        $list = $this->start()->json('data.id');
        $this->assertThrows(fn () => CheckListItem::query()->create(['check_list_id' => $list, 'sample_container_id' => $id, 'is_expected' => false]), \Illuminate\Database\UniqueConstraintViolationException::class);
    }

    public function test_a_scan_can_be_taken_back_and_a_closed_list_stays(): void
    {
        [$a, $b] = $this->bottles(2);
        $list = $this->start(['expected' => ['container_ids' => [$a]]])->json('data.id');
        $this->add1($list, $a);
        $this->add1($list, $b);
        $this->ask('DELETE', "/check-lists/{$list}/items/{$a}")->assertOk()->assertJsonPath('data.counts', ['expected' => 1, 'found' => 0, 'missing' => 1, 'unexpected' => 1]);
        $this->ask('DELETE', "/check-lists/{$list}/items/{$b}")->assertOk()->assertJsonPath('data.counts.unexpected', 0);
        $this->ask('POST', "/check-lists/{$list}/close")->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.can.scan', false);
        $this->add1($list, $a)->assertConflict()->assertJsonPath('code', 'list_closed');
    }

    public function test_a_batch_list_starts_empty_and_reports_repeats(): void
    {
        $id = $this->bottles()[0];
        $key = (string) Str::uuid();
        $list = $this->start(['kind' => 'batch', 'request_key' => $key])->assertCreated()->assertJsonCount(0, 'data.items')->json('data.id');
        $this->assertSame($list, $this->start(['kind' => 'batch', 'request_key' => $key])->json('data.id'));
        $this->add1($list, $id)->assertJsonPath('data.result', 'added');
        $this->add1($list, $id)->assertJsonPath('data.result', 'repeat')->assertJsonCount(1, 'data.list.items');
    }

    public function test_what_does_not_belong_there_is_not_added(): void
    {
        $this->bottles();
        $list = $this->start()->json('data.id');
        $this->ask('POST', "/check-lists/{$list}/scans", ['code' => 'https://evil.example/s/abc'])->assertNotFound()->assertJsonPath('code', 'sample_not_found');
        $foreign = $this->foreignContainer();
        $this->ask('POST', "/check-lists/{$list}/scans", ['code' => $this->foreignCode($foreign)])->assertNotFound();
        $this->start(['expected' => ['container_ids' => [$foreign]]])->assertUnprocessable();
        $this->by($this->newcomer())->ask('GET', "/check-lists/{$list}")->assertNotFound();
    }
}
