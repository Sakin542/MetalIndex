<?php

namespace Tests\Feature\Field;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\FieldDevice;
use App\Models\FieldNote;
use App\Models\FieldSignature;
use App\Models\Organization;
use App\Models\Sample;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who may see and do what: 404 for strangers, 403 for members without the permission. */
class FieldAccessTest extends FieldTestCase
{
    /** Method and address => what somebody outside the project gets. ResearchApiIsolationTest reads the keys. */
    public const ENDPOINTS = [
        // Their own phone and answers only: test_nothing_of_another_organization.
        'POST sync/batch' => 200, 'POST sync/status' => 200, 'GET field/devices' => 200, 'POST sync/photos' => 200, 'PATCH sync/photos/{}' => 404,
        'POST field/devices/{}/block' => 404, 'GET projects/{}/field-monitor' => 404, 'POST projects/{}/held-records' => 404,
        'GET visits/{}/offline-package' => 404, 'GET visits/{}/field-record' => 404, 'GET visits/{}/notes' => 404, 'GET visits/{}/signatures' => 404, 'GET visits/{}/signatures/{}/image' => 404, 'GET visits/{}/validation' => 404,
        'POST visits/{}/field-record/pdf' => 404, 'GET visits/{}/field-record/pdf' => 404, 'POST visits/{}/start' => 404, 'POST visits/{}/pause' => 404, 'POST visits/{}/resume' => 404, 'POST visits/{}/finish' => 404,
        'PUT visits/{}/sites/{}/status' => 404, 'POST visits/{}/notes' => 404, 'PUT visits/{}/notes/{}/closed' => 404, 'POST visits/{}/signatures' => 404, 'DELETE visits/{}/photos/{}' => 404, 'POST visits/{}/reopen' => 404,
        'POST visits/{}/sites/{}/decision' => 404, 'GET visits/{}/photos/{}/image' => 404,
    ];

    public function test_nobody_outside_the_project_gets_anything(): void
    {
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'Private remark', 'mark' => 'problem']));
        $this->signed();
        $this->package();
        $other = Organization::factory()->create();
        $ids = ['visits' => $this->visitId, 'projects' => $this->project->id, 'sites' => $this->sites[0]->id, 'notes' => FieldNote::query()->sole()->id, 'signatures' => FieldSignature::query()->sole()->id, 'devices' => FieldDevice::query()->firstOrFail()->id, 'photos' => 1];
        $body = [
            'device' => (string) Str::uuid(), 'sent_at' => now()->toIso8601String(), 'keys' => [(string) Str::uuid()], 'items' => [$this->water()], 'visits' => [], 'uuid' => (string) Str::uuid(), 'key' => (string) Str::uuid(), 'visit_id' => $this->visitId, 'kind' => 'photo', 'recorded_at' => now()->toIso8601String(),
            'values' => ['size' => 10, 'sha256' => str_repeat('a', 64), 'category' => 'label', 'source' => 'camera'], 'reason' => 'x', 'blocked' => true, 'closed' => true, 'approve' => true, 'ids' => [1], 'accept' => true, 'status' => 'done', 'body' => 'x',
        ];
        $before = fn () => DB::table('field_sync_records')->where('status', 'saved')->count() + DB::table('field_notes')->count() + DB::table('samples')->count() + DB::table('field_signatures')->count();
        $count = $before();
        foreach ([[$this->newcomer(), $this->org->id], [$this->member(OrganizationRole::Owner, organization: $other)->user, $other->id]] as [$who, $organization]) {
            $this->actAs($who);
            foreach (self::ENDPOINTS as $endpoint => $status) {
                [$method, $path] = explode(' ', $endpoint);
                $path = preg_replace_callback('#([a-z]+)/\{\}#', fn (array $m) => "{$m[1]}/".($m[1] === 'photos' && str_starts_with($path, 'sync') ? Str::uuid() : $ids[$m[1]]), $path);
                $query = ['GET visits/{}/offline-package' => '?device='.Str::uuid(), 'PATCH sync/photos/{}' => "?device={$body['device']}&offset=0"][$endpoint] ?? '';
                $answer = $this->ask($method, "/{$path}{$query}", $method === 'GET' ? [] : $body, $organization);
                $this->assertSame($status, $answer->status(), "{$endpoint}: {$answer->getContent()}");
                $this->assertStringNotContainsString('Private remark', $answer->getContent());
            }
        }
        $this->assertSame($count, $before());
    }

    private function answerOf(User $user, string $method, string $path, array $data = []): int
    {
        return $this->by($user)->ask($method, $path, $data)->status();
    }

    public function test_every_role_on_every_address(): void
    {
        $at = "/visits/{$this->visitId}";
        $this->start();
        $phone = (string) Str::uuid();
        $stranger = $this->newcomer();
        $note = ['uuid' => (string) Str::uuid(), 'kind' => 'note', 'body' => 'x'];
        // manager, researcher of the team, analyst, viewer, not a member
        foreach ([
            ['GET', "{$at}/offline-package?device={$phone}", [], [200, 200, 403, 403, 404]],
            ['GET', "{$at}/field-record", [], [200, 200, 200, 404, 404]],
            ['GET', "{$at}/validation", [], [200, 200, 403, 404, 404]],
            ['GET', "{$at}/signatures", [], [200, 200, 200, 404, 404]],
            ['POST', "{$at}/start", [], [200, 200, 403, 403, 404]],
            ['POST', "{$at}/notes", $note, [200, null, 403, 403, 404]],
            ['POST', "{$at}/reopen", ['reason' => 'x'], [409, 403, 403, 403, 404]],
            ['GET', "{$this->path}/field-monitor", [], [200, 403, 403, 403, 404]],
            ['POST', "{$this->path}/held-records", ['ids' => [1], 'accept' => true], [409, 403, 403, 403, 404]],
            ['POST', "{$at}/field-record/pdf", [], [202, 202, 403, 404, 404]],
        ] as [$method, $path, $data, $expected]) {
            foreach ([$this->manager, $this->researcher, $this->analyst, $this->viewer, $stranger] as $i => $user) {
                $expected[$i] === null || $this->assertSame($expected[$i], $this->answerOf($user, $method, $path, $data), "{$method} {$path} {$i}");
            }
        }
        // A researcher who is not in the team of the visit does not collect for it.
        $other = $this->user(UserRole::Researcher);
        $this->member(user: $other);
        $this->project->members()->attach($other->id, ['member_role' => 'researcher']);
        $this->assertSame(403, $this->answerOf($other, 'POST', "{$at}/start"));
        $this->assertSame(200, $this->answerOf($other, 'GET', "{$at}/field-record"));
    }

    public function test_a_viewer_reads_a_finished_visit_without_notes_and_pictures(): void
    {
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'Private remark', 'mark' => 'problem']));
        $this->signed();
        $record = $this->by($this->viewer)->ask('GET', "/visits/{$this->visitId}/field-record")->assertOk();
        $this->assertSame([[], [], [], []], [$record->json('data.notes'), $record->json('data.problems'), $record->json('data.phones'), $record->json('data.held')]);
        $this->assertCount(2, $record->json('data.samples'));
        $this->assertStringNotContainsString('Private remark', $record->getContent());
        $this->assertNull($record->json('data.sites.0.directions'));
        $this->ask('GET', "/visits/{$this->visitId}/notes")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_analyst_reads_what_belongs_to_samples_they_can_see(): void
    {
        $mine = (string) Str::uuid();
        $this->saved($this->water([], $mine));
        $this->saved($this->water(['sampling_site_id' => "#{$this->sites[1]->id}"]));
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'About mine', 'sample' => $mine]));
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'About the visit']));
        $before = $this->by($this->analyst)->ask('GET', "/visits/{$this->visitId}/field-record")->assertOk()->json('data');
        $seen = Sample::query()->visibleTo($this->analyst)->pluck('id')->all();
        $this->assertSame($seen, array_column($before['samples'], 'id'));
        $this->assertNotContains('About the visit', array_column($before['notes'], 'body'));
    }

    public function test_nothing_of_another_organization(): void
    {
        $this->signed();
        $other = Organization::factory()->create();
        $boss = $this->member(OrganizationRole::Owner, organization: $other)->user;
        $this->actAs($boss);
        foreach (["/visits/{$this->visitId}/field-record", "/visits/{$this->visitId}/offline-package?device=".Str::uuid(), "{$this->path}/field-monitor"] as $path) {
            $this->assertSame(404, $this->ask('GET', $path, [], $other->id)->status(), $path);
        }
        $answer = $this->ask('POST', '/sync/batch', ['device' => (string) Str::uuid(), 'sent_at' => now()->toIso8601String(), 'items' => [$this->water()], 'visits' => []], $other->id)->assertOk()->json('data.results.0');
        $this->assertSame(['refused', 'visit_not_found'], [$answer['status'], $answer['code']]);
        $this->assertSame(2, Sample::query()->count());
        $this->assertSame(0, $this->inOrganization($other->id, fn () => FieldNote::query()->count()));
    }

    public function test_a_signed_out_device_gets_nothing_any_more(): void
    {
        config(['session.driver' => 'database']);
        $this->package()->assertOk();
        $device = FieldDevice::query()->sole();
        $this->by($this->manager)->ask('POST', "/field/devices/{$device->id}/block", ['blocked' => true])->assertOk()->assertJsonPath('data.signed_out', true);
        $this->actAs($this->researcher);
        $this->package()->assertForbidden()->assertJsonPath('code', 'device_blocked');
        $this->sync([$this->water()])->assertForbidden()->assertJsonPath('code', 'device_blocked');
        $this->ask('POST', '/sync/status', ['device' => $this->phone, 'keys' => []])->assertForbidden();
        // Whoever holds the phone cannot let it in again.
        $this->ask('POST', "/field/devices/{$device->id}/block", ['blocked' => false])->assertForbidden();
        $this->by($this->newcomer())->ask('POST', "/field/devices/{$device->id}/block", ['blocked' => false])->assertNotFound();
        $this->by($this->manager)->ask('POST', "/field/devices/{$device->id}/block", ['blocked' => false])->assertOk();
        $this->by($this->researcher);
        $this->package()->assertOk();
        $this->ask('GET', '/field/devices')->assertOk()->assertJsonCount(1, 'data');
        // Of oneself, e.g. a lost phone.
        $this->ask('POST', "/field/devices/{$device->id}/block", ['blocked' => true])->assertOk();
    }

    public function test_text_from_the_field_is_cleaned(): void
    {
        $this->saved($this->item('note', ['kind' => 'note', 'body' => "<script>alert(1)</script>\u{202E}\u{0007} ok "]));
        $this->assertSame('<script>alert(1)</script> ok', FieldNote::query()->sole()->body); // shown as text, never as HTML
        $this->assertSame(0, DB::table('activity_logs')->where('new_values', 'like', '%alert(1)%')->orWhere('description', 'like', '%alert(1)%')->count());
    }
}
