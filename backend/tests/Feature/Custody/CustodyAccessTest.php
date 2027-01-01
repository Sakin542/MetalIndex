<?php

namespace Tests\Feature\Custody;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\CustodyExport;
use App\Models\CustodyProblem;
use App\Models\FieldSignature;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Who may see and do what: 404 for strangers, 403 for members without the permission. */
class CustodyAccessTest extends CustodyTestCase
{
    /** Method and address => what somebody outside the project and its laboratory gets. ResearchApiIsolationTest reads the keys. */
    public const ENDPOINTS = [
        'GET projects/{}/transfers' => 404, 'POST projects/{}/transfers' => 404, 'GET projects/{}/custody-board' => 404, 'POST transfers' => 422, 'GET transfer-options' => 404,
        'GET transfers/{}' => 404, 'PUT transfers/{}' => 404, 'POST transfers/{}/check' => 404, 'POST transfers/{}/send' => 404, 'POST transfers/{}/pick-up' => 404, 'POST transfers/{}/hand-over' => 404, 'POST transfers/{}/accept' => 404,
        'POST transfers/{}/refuse' => 404, 'POST transfers/{}/cancel' => 404, 'POST transfers/{}/items/{}/resolve' => 404, 'POST transfers/{}/photos' => 404, 'GET transfers/{}/photos/{}/image' => 404, 'GET transfers/{}/signatures/{}/image' => 404,
        'POST transfers/{}/scans' => 404, 'DELETE transfers/{}/scans/{}' => 404, 'PUT transfers/{}/items' => 404, 'POST transfers/{}/temperatures' => 404, 'POST transfers/{}/receive' => 404, 'POST transfers/{}/pdf' => 404, 'GET transfers/{}/csv' => 404,
        'POST containers/{}/analysis-use' => 404, 'POST containers/{}/sub-samples' => 404, 'POST containers/{}/disposal' => 404, 'POST containers/{}/seal' => 404, 'PUT containers/{}/hold' => 404,
        'POST analysis-uses/{}/end' => 404, 'POST disposals/{}/decide' => 404, 'POST disposals/{}/finish' => 404, 'POST custody-problems/{}/explain' => 404,
        'GET samples/{}/custody' => 404, 'GET samples/{}/custody/verify' => 404, 'POST samples/{}/custody/pdf' => 404, 'GET samples/{}/custody/csv' => 404, 'GET custody-exports/{}' => 404, 'GET custody-exports/{}/file' => 404,
        'GET storage-places/{}' => 404, 'PUT storage-places/{}' => 404, 'GET storage-places/{}/label' => 404, 'POST storage-places/{}/stock-checks' => 404, 'POST storage-places/{}/temperatures' => 404, 'GET laboratories/{}/custody-board' => 404,
        // Lists: 200 with nothing of others in them.
        'GET me/custody' => 200, 'GET disposals' => 200, 'GET storage-places' => 200, 'GET storage-ending' => 200, 'GET custody-laboratories' => 200,
        // Setting up is refused or checked before anything is saved.
        'POST storage-places' => null, 'GET storage-places/people' => null, 'POST laboratories/{}/members' => null, 'DELETE laboratories/{}/members/{}' => null, 'PUT laboratories/{}/receipt-settings' => null,
    ];

    /** @return array{ids: array<string, int>, a: int} One of everything, in the laboratory */
    private function everything(): array
    {
        $this->setting('sample_keep_days', 1);
        [$a, $b] = $this->bottles(2);
        $sent = $this->onTheWay([$a, $b], ['notes' => 'Private remark']);
        $this->by($this->analyst)->examine($sent, $a, ['condition' => 'damaged', 'result' => 'problem', 'reason' => 'Private remark'])->assertSuccessful();
        $this->examine($sent, $b)->assertOk();
        $this->complete($sent)->assertOk();
        $shelf = $this->shelf($this->analyst, $this->laboratory, ['name' => 'Private remark', 'path' => 'Private remark']);
        $use = $this->act('POST', "/containers/{$b}/analysis-use", ['metal_ids' => [$this->metal()], 'reason' => 'Private remark'])->assertCreated()->json('data.id');
        $disposal = $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'Private remark'])->assertCreated()->json('data.id');
        $export = $this->by($this->manager)->act('POST', "/transfers/{$sent['id']}/pdf")->assertStatus(202)->json('data.id');

        return ['a' => $a, 'ids' => [
            'projects' => $this->project->id, 'transfers' => $sent['id'], 'items' => $a, 'scans' => $a, 'photos' => 1, 'signatures' => FieldSignature::query()->where('sample_transfer_id', $sent['id'])->value('id'), 'containers' => $a, 'analysis-uses' => $use, 'disposals' => $disposal,
            'custody-problems' => CustodyProblem::query()->value('id'), 'samples' => $this->box1($a)->sample_id, 'custody-exports' => $export, 'storage-places' => $shelf->id, 'laboratories' => $this->laboratory->id, 'members' => $this->analyst->id,
        ]];
    }

    public function test_nobody_outside_gets_anything(): void
    {
        ['a' => $a, 'ids' => $ids] = $this->everything();
        $other = Organization::factory()->create();
        $wrong = [];
        $tables = ['custody_events', 'sample_transfers', 'sample_transfer_items', 'analysis_uses', 'disposals', 'storage_places', 'temperature_entries', 'laboratory_members', 'custody_exports', 'custody_seals', 'check_lists', 'attachments'];
        $state = fn () => array_map(fn (string $t) => DB::table($t)->count(), $tables) + ['holder' => $this->box1($a)->getAttributes()['version'] ?? $this->box1($a)->updated_at];
        $before = $state();
        $body = [
            ...$this->signed(), 'type' => 'person', 'containers' => [['id' => $a]], 'version' => 1, 'to_user_id' => $this->researcher->id, 'carrier_name' => 'x', 'carrier_person' => 'x', 'carrier_proof' => 'x', 'outside_name' => 'x', 'outside_organization' => 'x', 'outside_proof' => 'x',
            'items' => [['container_id' => $a, 'result' => 'accepted']], 'reason' => 'x', 'what' => 'lost', 'code' => $this->code($a)->code, 'value' => 4, 'thermometer' => 'T1', 'measured_at' => now()->toIso8601String(), 'metal_ids' => [$this->metal()], 'parts' => [['sub_kind' => 'aliquot', 'taken' => 1, 'taken_unit' => 'mL']],
            'number' => 'S-1', 'on' => true, 'outcome' => 'returned', 'approve' => true, 'method' => 'x', 'explanation' => 'x', 'kind' => 'shelf', 'name' => 'x', 'responsible_id' => $this->analyst->id, 'temperature_min' => 1, 'temperature_max' => 5, 'sample_number_format' => null, 'user_id' => $this->analyst->id,
        ];
        foreach ([[$this->another(UserRole::Researcher), $this->org->id], [$this->another(UserRole::LabAnalyst), $this->org->id], [$this->member(OrganizationRole::Owner, organization: $other)->user, $other->id]] as [$who, $organization]) {
            $this->actAs($who);
            foreach (self::ENDPOINTS as $endpoint => $status) {
                [$method, $path] = explode(' ', $endpoint);
                $path = preg_replace_callback('#([a-z-]+)/\{\}#', fn (array $m) => "{$m[1]}/{$ids[$m[1]]}", $path);
                $query = ['GET transfer-options' => "?container_id={$a}", 'GET storage-places/{}/label' => '?symbol=qr', 'GET storage-places/people' => "?laboratory_id={$this->laboratory->id}"][$endpoint] ?? '';
                $data = $endpoint === 'POST storage-places' ? [...$body, 'code' => 'NEW-1', 'laboratory_id' => $this->laboratory->id] : ($endpoint === 'PUT transfers/{}/items' ? [...$body, 'containers' => [$a]] : $body);
                $answer = $method === 'GET' ? $this->ask('GET', "/{$path}{$query}", [], $organization) : $this->ask($method, "/{$path}", ['request_key' => (string) Str::uuid(), ...$data], $organization);
                $status === null ? $this->assertContains($answer->getStatusCode(), [403, 404, 422], $endpoint) : ($status === $answer->getStatusCode() || $wrong[] = "{$endpoint} for user {$who->id} in {$organization}: {$answer->getStatusCode()} {$answer->getContent()}");
                $this->assertStringNotContainsString('Private remark', (string) $answer->getContent(), $endpoint);
                $this->assertStringNotContainsString($this->box1($a)->sample->sample_code, (string) $answer->getContent(), $endpoint);
            }
        }
        $this->assertSame([], $wrong);
        $this->assertEquals($before, $state());
    }

    public function test_every_role_on_every_address(): void
    {
        ['a' => $a, 'ids' => $ids] = $this->everything();
        $sample = "/samples/{$ids['samples']}";
        $transfer = "/transfers/{$ids['transfers']}";
        $shelf = "/storage-places/{$ids['storage-places']}";
        $stranger = $this->another(UserRole::Researcher);
        $wrong = [];
        // manager, researcher of the team, analyst of the laboratory, viewer of the project, not a member
        foreach ([
            ['GET', "{$this->path}/custody-board?show=problems", [], [200, 200, 404, 200, 404]],
            ['GET', "/laboratories/{$this->laboratory->id}/custody-board", [], [404, 404, 200, 404, 404]],
            ['GET', "{$this->path}/transfers", [], [200, 200, 404, 200, 404]],
            ['GET', $transfer, [], [200, 200, 200, 200, 404]],
            ['GET', "{$transfer}/csv", [], [200, 403, 403, 403, 404]],
            ['POST', "{$transfer}/pdf", [], [202, 403, 403, 403, 404]],
            ['GET', "{$sample}/custody", [], [200, 200, 200, 200, 404]],
            ['GET', "{$sample}/custody/verify", [], [200, 200, 200, 200, 404]],
            ['GET', "{$transfer}/signatures/{$ids['signatures']}/image", [], [404, 404, 404, 403, 404]], // typed, so there is no picture
            ['POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->metal()]], [403, 403, 422, 403, 404]],
            ['POST', "/containers/{$a}/sub-samples", ['parts' => [['sub_kind' => 'aliquot']]], [403, 403, 422, 403, 404]],
            ['POST', "/containers/{$a}/seal", ['number' => 'S-1'], [403, 403, 200, 403, 404]],
            ['PUT', "/containers/{$a}/hold", ['on' => true, 'reason' => 'x'], [200, 403, 409, 403, 404]],
            ['POST', "/custody-problems/{$ids['custody-problems']}/explain", ['explanation' => 'x', 'version' => 1], [200, 403, 403, 403, 404]],
            ['POST', "/disposals/{$ids['disposals']}/decide", ['approve' => true, 'version' => 99], [409, 403, 409, 403, 404]],
            ['POST', "{$shelf}/temperatures", ['value' => 4, 'thermometer' => 'T1', 'measured_at' => now()->toIso8601String()], [404, 404, 201, 404, 404]],
            ['POST', "/laboratories/{$this->laboratory->id}/members", ['user_id' => $this->analyst->id], [403, 403, 403, 403, 403]],
        ] as [$method, $path, $data, $expected]) {
            foreach ([$this->manager, $this->researcher, $this->analyst, $this->viewer, $stranger] as $i => $user) {
                $answer = $method === 'GET' ? $this->by($user)->ask('GET', $path) : $this->by($user)->act($method, $path, $data);
                $expected[$i] === $answer->getStatusCode() || $wrong[] = "{$method} {$path} {$i}: {$answer->getStatusCode()} {$answer->getContent()}";
            }
        }
        $this->assertSame([], $wrong);
    }

    public function test_a_viewer_reads_the_history_without_contacts_notes_and_signatures(): void
    {
        ['ids' => $ids] = $this->everything();
        $seen = $this->by($this->viewer)->ask('GET', "/transfers/{$ids['transfers']}")->assertOk();
        $this->assertSame([null, null, false], [$seen->json('data.notes'), $seen->json('data.items.0.reason'), $seen->json('data.signatures.0.has_image')]);
        $this->assertStringNotContainsString('Private remark', json_encode([$seen->json('data.notes'), $seen->json('data.items')]));
        $this->assertSame([], array_keys(array_filter($seen->json('data.can'))));
        $this->by($this->researcher)->ask('GET', "/transfers/{$ids['transfers']}")->assertJsonPath('data.notes', 'Private remark');
    }

    /** A laboratory works with the sample, and learns nothing else about its project. */
    public function test_a_laboratory_gets_its_samples_without_the_project(): void
    {
        ['a' => $a, 'ids' => $ids] = $this->everything();
        $sample = $this->box1($a)->sample;
        $sample->forceFill(['latitude' => 23.711111, 'longitude' => 90.422222, 'sample_description' => 'Note of the field team'])->save();
        DB::table('custody_events')->update(['latitude' => 23.711111, 'longitude' => 90.422222]);
        $this->project->forceFill(['name' => 'Hidden project', 'project_code' => 'HID-99'])->save();
        $sample->samplingSite->forceFill(['site_name' => 'Hidden site', 'site_code' => 'HSITE-9'])->save();
        $this->fresh();
        $record = "/samples/{$sample->id}";
        $this->by($this->analyst);
        foreach ([$record, '/samples', '/samples/board', '/samples/summary', '/samples/export', '/sample-transfers', "{$record}/timeline", "{$record}/custody", "{$record}/custody/verify", "/transfers/{$ids['transfers']}", "/containers/{$a}", "/containers/{$a}/custody-events",
            "/scan/{$this->code($a)->code}", '/me/custody', '/disposals', "/laboratories/{$this->laboratory->id}/custody-board?show=problems", "/storage-places/{$ids['storage-places']}", '/storage-places', '/storage-ending', '/notifications', '/custody-laboratories', "/transfer-options?container_id={$a}"] as $path) {
            $answer = $this->ask('GET', $path)->assertSuccessful();
            $text = $answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
            foreach (['Hidden project', 'HID-99', 'Hidden site', 'HSITE-9', '23.711', '90.422', 'Note of the field team'] as $secret) {
                $this->assertStringNotContainsString($secret, $text, $path);
            }
        }
        $this->ask('GET', $record)->assertJsonPath('data.sample_code', $sample->sample_code)->assertJsonPath('data.project', null)->assertJsonPath('data.can.update', false);
        $this->assertSame(['correction', 'custody'], collect($this->ask('GET', "{$record}/timeline")->json('data.entries'))->pluck('kind')->push('correction')->unique()->sort()->values()->all());
        $this->ask('GET', "{$record}/history")->assertNotFound();
        $this->ask('GET', "{$record}/photos")->assertNotFound();
        $this->ask('GET', '/samples')->assertJsonCount(0, 'data');
        $this->by($this->researcher)->ask('GET', $record)->assertJsonPath('data.project.name', 'Hidden project');
    }

    /** What moves when a project stops can still arrive and be kept. */
    public function test_a_closed_project_sends_nothing_new_to_a_laboratory(): void
    {
        [[$a], [$b]] = [$this->bottles(), $this->bottles()];
        $sent = $this->onTheWay([$a]);
        $draft = $this->prepare([$b]);
        $this->project->forceFill(['status' => 'on_hold'])->save();
        $this->fresh();
        $this->by($this->researcher)->dispatch($draft)->assertConflict();
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk();
        $back = $this->dispatch($this->prepare([$a], ['type' => 'return', 'to_user_id' => $this->researcher->id]))->assertOk()->json('data');
        $this->by($this->researcher)->act('POST', "/transfers/{$back['id']}/accept", [...$this->signed(), 'version' => $back['version'], 'items' => [['container_id' => $a, 'result' => 'accepted']]])->assertOk();
        $this->custody($a, 'stored', ['storage_place_id' => $this->shelf($this->manager)->id])->assertCreated();
        $this->assertSame('stored', $this->sampleStatus($a));
        $this->assertSame(0, CustodyExport::query()->count());
    }
}
