<?php

namespace Tests\Feature\Custody;

use App\Enums\UserRole;
use App\Models\CheckList;
use App\Models\CustodyProblem;
use App\Models\SampleContainer;
use App\Models\StoragePlace;

class StorageTest extends CustodyTestCase
{
    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function place(array $values): array
    {
        return $this->ask('POST', '/storage-places', ['kind' => 'room', 'code' => 'R1', 'name' => 'Room 1', 'responsible_id' => $this->manager->id, ...$values])->assertCreated()->json('data');
    }

    public function test_places_are_a_tree_with_ranges_and_counts(): void
    {
        $room = $this->place([]);
        $fridge = $this->place(['kind' => 'fridge', 'code' => 'F1', 'name' => 'Fridge', 'parent_id' => $room['id'], 'temperature_min' => 2, 'temperature_max' => 6]);
        $shelf = $this->place(['kind' => 'shelf', 'code' => 'S1', 'name' => 'Top', 'parent_id' => $fridge['id']]);
        $this->assertSame('Room 1 / Fridge / Top', $shelf['path']);
        $this->ask('POST', '/storage-places', ['kind' => 'room', 'code' => 'R2', 'name' => 'x', 'parent_id' => $shelf['id'], 'responsible_id' => $this->manager->id])->assertStatus(422);
        $this->ask('POST', '/storage-places', ['kind' => 'shelf', 'code' => 'S1', 'name' => 'x', 'responsible_id' => $this->manager->id])->assertStatus(422)->assertJsonPath('errors.code.0', 'This code is used already.');
        $this->ask('POST', '/storage-places', ['kind' => 'shelf', 'code' => 'S2', 'name' => 'x', 'responsible_id' => $this->viewer->id])->assertStatus(422);
        [$a] = $this->bottles();
        $this->by($this->researcher)->custody($a, 'stored', ['storage_place_id' => $shelf['id'], 'confirmed' => true])->assertCreated();
        $rows = collect($this->ask('GET', '/storage-places')->assertOk()->json('data.places'))->keyBy('code');
        $this->assertSame([0, 1, '2 to 6 °C', '2 to 6 °C', 'Range not set'], [$rows['R1']['here'], $rows['R1']['inside'], $rows['F1']['range'], $rows['S1']['range'], $rows['R1']['range']]);
        $renamed = $this->by($this->manager)->ask('PUT', "/storage-places/{$room['id']}", ['kind' => 'room', 'code' => 'R1', 'name' => 'Cold room', 'responsible_id' => $this->manager->id, 'version' => 1])->assertOk();
        $this->assertSame('Cold room / Fridge / Top', StoragePlace::query()->findOrFail($shelf['id'])->path);
        $this->ask('PUT', "/storage-places/{$room['id']}", ['kind' => 'room', 'code' => 'R1', 'name' => 'Room', 'responsible_id' => $this->manager->id, 'is_active' => false, 'version' => $renamed->json('data.version')])->assertStatus(422);
        $this->ask('GET', "/storage-places/{$room['id']}")->assertOk()->assertJsonCount(1, 'data.containers')->assertJsonPath('data.hidden', 0);
        $this->by($this->researcher)->ask('POST', '/storage-places', ['kind' => 'shelf', 'code' => 'S9', 'name' => 'x', 'responsible_id' => $this->researcher->id])->assertForbidden();
    }

    public function test_put_in_move_and_take_out(): void
    {
        $small = $this->shelf($this->manager, values: ['capacity' => 1]);
        $other = $this->shelf($this->manager);
        [$a, $b] = $this->bottles(2);
        $this->by($this->researcher)->custody($a, 'stored', ['storage_place_id' => $small->id])->assertCreated();
        $this->assertSame([null, $small->id, 'stored'], [$this->box1($a)->holder_id, $this->box1($a)->storage_place_id, $this->sampleStatus($a) === 'collected' ? 'stored' : 'x']); // the other bottle is with the team
        $this->custody($b, 'stored', ['storage_place_id' => $small->id])->assertConflict()->assertJsonPath('code', 'storage_warning');
        $this->custody($b, 'stored', ['storage_place_id' => $small->id, 'confirmed' => true])->assertCreated();
        $this->assertSame('stored', $this->sampleStatus($a));
        $this->custody($a, 'stored', ['storage_place_id' => $other->id])->assertCreated();
        $this->custody($a, 'taken')->assertCreated();
        $this->assertSame([$this->researcher->id, null, 'collected'], [$this->box1($a)->holder_id, $this->box1($a)->storage_place_id, $this->sampleStatus($a)]);

        // A place of a laboratory needs a transfer.
        $this->custody($a, 'stored', ['storage_place_id' => $this->shelf($this->analyst, $this->laboratory)->id])->assertStatus(422);
    }

    public function test_a_temperature_outside_the_range_is_a_problem_of_what_lies_there(): void
    {
        $fridge = $this->shelf($this->manager, values: ['kind' => 'fridge', 'temperature_min' => 2, 'temperature_max' => 6]);
        [$a, $b] = $this->bottles(2);
        $this->by($this->researcher)->custody($a, 'stored', ['storage_place_id' => $fridge->id, 'confirmed' => true])->assertCreated();
        $type = fn (float $v) => $this->act('POST', "/storage-places/{$fridge->id}/temperatures", ['value' => $v, 'thermometer' => 'T-1', 'measured_at' => now()->toIso8601String()]);
        $type(4)->assertCreated()->assertJsonPath('data.entry.is_outside', false)->assertJsonPath('data.affected_count', 0);
        $this->liveIn('custody', $this->manager, $this->analyst);
        $type(11)->assertCreated()->assertJsonPath('data.entry.is_outside', true)->assertJsonPath('data.affected.0.id', $a);
        $this->assertSame([$a], CustodyProblem::query()->where('kind', 'temperature')->pluck('sample_container_id')->all());
        $this->assertTrue($this->manager->notifications()->where('type', 'container_problem')->exists());
        $this->assertNotEmpty(array_filter($this->sent(), fn (array $m) => in_array($this->manager->id, $m[1], true)));
        $this->by($this->viewer);
        $type(4)->assertForbidden();
    }

    public function test_a_stock_check_finds_what_is_missing_and_what_is_too_much(): void
    {
        $place = $this->shelf($this->manager);
        [$a, $b, $c] = $this->bottles(3);
        foreach ([$a, $b] as $id) {
            $this->by($this->researcher)->custody($id, 'stored', ['storage_place_id' => $place->id])->assertCreated();
        }
        $list = $this->act('POST', "/storage-places/{$place->id}/stock-checks", ['name' => 'June'])->assertCreated()->assertJsonPath('data.counts.expected', 2)->json('data');
        $scan = fn (int $id) => $this->ask('POST', "/check-lists/{$list['id']}/scans", ['code' => $this->code($id)->code])->assertOk();
        $scan($a)->assertJsonPath('data.result', 'found');
        $scan($c)->assertJsonPath('data.result', 'unexpected')->assertJsonPath('data.list.counts', ['expected' => 2, 'found' => 1, 'missing' => 1, 'unexpected' => 1]);
        $this->by($this->another(UserRole::LabAnalyst))->ask('GET', "/check-lists/{$list['id']}")->assertOk()->assertJsonPath('data.hidden', 3)->assertJsonCount(0, 'data.items');
        $this->ask('POST', "/check-lists/{$list['id']}/scans", ['code' => $this->code($b)->code])->assertForbidden();
        $this->by($this->researcher)->ask('POST', "/check-lists/{$list['id']}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame($place->id, CheckList::query()->findOrFail($list['id'])->storage_place_id);
        $scanLab = $this->shelf($this->analyst, $this->laboratory);
        $this->act('POST', "/storage-places/{$scanLab->id}/stock-checks", ['name' => 'x'])->assertNotFound();
    }

    public function test_what_ends_soon_needs_a_number_of_days(): void
    {
        $this->bottles();
        $this->ask('GET', '/storage-ending')->assertOk()->assertJsonPath('meta.keep_days', null)->assertJsonCount(0, 'data');
        $this->setting('sample_keep_days', 20);
        $this->ask('GET', '/storage-ending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.keep_until', '2026-07-04');
        $this->setting('sample_keep_days', 400);
        $this->ask('GET', '/storage-ending')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, SampleContainer::query()->where('custody_state', 'held')->count()); // nothing happens by itself
    }
}
