<?php

namespace Tests\Feature\Field;

use App\Models\FieldNote;
use App\Models\FieldSignature;
use App\Models\Sample;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SignatureTest extends FieldTestCase
{
    public function test_the_server_only_signs_what_it_has_itself(): void
    {
        $this->finished();
        $answer = $this->send($this->signature(['fingerprint' => str_repeat('a', 64)]));
        $this->assertSame(['attention', 'record_differs'], [$answer['status'], $answer['code']]);
        $this->assertStringStartsWith("metalindex-field-record/1\n[\"visit\"", $answer['details']['record']);
        $this->assertSame([], Storage::disk('local')->allFiles("organizations/{$this->org->id}/field-signatures"));
        // Somebody else changed the record after the person looked at it.
        $item = $this->signature();
        $this->ask('PUT', '/samples/'.Sample::query()->firstOrFail()->id, ['version' => Sample::query()->firstOrFail()->version, 'weather' => 'Storm', 'reason' => 'Correction'])->assertOk();
        $this->assertSame('record_differs', $this->send($item)['code']);
        $this->saved($this->signature());
    }

    public function test_a_signed_record_is_locked(): void
    {
        $this->signed();
        $signature = FieldSignature::query()->sole();
        $this->assertSame([$this->researcher->id, 'collector', 1, 'valid'], [$signature->user_id, $signature->role, $signature->revision, $signature->status]);
        $this->assertSame(hash('sha256', $signature->record), $signature->fingerprint);
        $sample = Sample::query()->firstOrFail();
        foreach ([
            $this->water(['unplanned_reason' => 'Late']), $this->item('note', ['kind' => 'note', 'body' => 'Late']), $this->item('site_status', ['site' => "#{$this->sites[0]->id}", 'status' => 'skipped', 'reason' => 'x']),
            $this->item('finish', ['at' => '2026-06-15T10:00:00Z']),
        ] as $item) {
            $this->assertSame('field_record_signed', $this->send($item)['code'], $item['kind']);
        }
        $this->by($this->manager)->ask('PUT', "/samples/{$sample->id}", ['version' => $sample->version, 'weather' => 'Storm', 'reason' => 'x'])->assertConflict()->assertJsonPath('code', 'field_record_signed');
        $this->ask('PUT', "/samples/{$sample->id}/status", ['status' => 'cancelled', 'version' => $sample->version, 'reason' => 'x'])->assertConflict();
        // Work that follows the field is not part of what was signed.
        $this->move(['id' => $sample->id], 'stored')->assertOk();
        $this->custody($sample->containers()->firstOrFail()->id, 'taken')->assertCreated();
        // The same signature is not used twice.
        $this->assertSame('field_record_signed', $this->by($this->researcher)->send($this->signature())['code']);
    }

    public function test_a_correction_keeps_the_old_signature_and_needs_a_new_one(): void
    {
        $this->signed();
        $this->ask('POST', "/visits/{$this->visitId}/reopen", ['reason' => 'x'])->assertForbidden();
        $this->by($this->manager)->ask('POST', "/visits/{$this->visitId}/reopen", [])->assertUnprocessable();
        $this->ask('POST', "/visits/{$this->visitId}/reopen", ['reason' => 'Wrong depth'])->assertOk()->assertJsonPath('data.visit.revision', 2)->assertJsonPath('data.visit.locked_at', null);
        $old = FieldSignature::query()->sole();
        $this->assertSame(['replaced', 1], [$old->status, $old->revision]);
        $this->actAs($this->researcher);
        $sample = Sample::query()->firstOrFail();
        $this->ask('PUT', "/samples/{$sample->id}", ['version' => $sample->version, 'depth_top' => 0.8, 'reason' => 'Wrong depth'])->assertOk();
        $this->assertSame('visit_not_ready', $this->send($this->signature())['code']);
        $this->saved($this->item('finish', ['at' => '2026-06-15T10:00:00Z']));
        $this->saved($this->signature());
        $this->assertSame([['replaced', 1], ['valid', 2]], FieldSignature::query()->orderBy('id')->get()->map(fn ($s) => [$s->status, $s->revision])->all());
        $this->assertNotSame($old->fingerprint, FieldSignature::query()->latest('id')->firstOrFail()->fingerprint);
        $this->assertStringContainsString('"0.5"', $old->refresh()->record);
    }

    public function test_a_correction_of_a_note(): void
    {
        $note = (string) Str::uuid();
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'Smells of oil'], $note));
        $this->assertSame('conflict', $this->send($this->item('note', ['kind' => 'correction', 'parent' => $note, 'body' => 'x']))['code']);
        $this->signed();
        $this->assertSame('field_record_signed', $this->send($this->item('note', ['kind' => 'note', 'body' => 'Changed', 'version' => 1], $note))['code']);
        $this->saved($this->item('note', ['kind' => 'correction', 'parent' => $note, 'body' => 'Smells of sulphur']));
        $this->assertSame(['Smells of oil', 'Smells of sulphur'], FieldNote::query()->orderBy('id')->pluck('body')->all());
        // It is not part of the signed text, which is still the same.
        $this->assertSame(FieldSignature::query()->sole()->fingerprint, hash('sha256', app(\App\Services\Field\FieldSignatures::class)->record($this->visit())));
    }

    public function test_the_second_signature(): void
    {
        $this->finished();
        $this->assertSame('conflict', $this->send($this->signature(['role' => 'witness']))['code']);
        $this->saved($this->signature());
        $this->assertSame('conflict', $this->send($this->signature(['role' => 'leader']))['code']); // the same person
        $this->saved($this->signature(['role' => 'witness', 'printed_name' => 'A Neighbour', 'method' => 'typed', 'image' => null]));
        $rows = $this->by($this->manager)->ask('GET', "/visits/{$this->visitId}/signatures")->assertOk()->json('data');
        $this->assertSame([[true, true], [false, false]], array_map(fn ($r) => [$r['verified'], $r['has_image']], $rows));
        $this->saved($this->signature(['role' => 'leader', 'printed_name' => 'M. Manager']));
        $this->setting('field_second_signature', 'off');
        $this->assertSame('conflict', $this->send($this->signature(['role' => 'witness']))['code']);
    }

    public function test_the_picture(): void
    {
        $this->finished();
        $empty = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($empty);
        foreach (['data:image/png;base64,'.base64_encode((string) ob_get_clean()), 'nonsense', null, 'data:image/png;base64,'.base64_encode('<svg/>')] as $image) {
            $this->assertSame('invalid', $this->send($this->signature(['image' => $image]))['code']);
        }
        $this->assertSame('invalid', $this->send($this->signature(['consent' => false]))['code']);
        $this->assertSame('invalid', $this->send($this->signature(['printed_name' => "\u{202E} "]))['code']);
        $this->saved($this->signature());
        $id = FieldSignature::query()->sole()->id;
        $this->assertStringNotContainsString('image_path', $this->ask('GET', "/visits/{$this->visitId}/field-record")->getContent());
        $image = $this->ask('GET', "/visits/{$this->visitId}/signatures/{$id}/image")->assertOk();
        $this->assertStringContainsString('no-store', $image->headers->get('Cache-Control'));
        $this->by($this->viewer)->ask('GET', "/visits/{$this->visitId}/signatures/{$id}/image")->assertForbidden();
        $this->by($this->newcomer())->ask('GET', "/visits/{$this->visitId}/signatures/{$id}/image")->assertNotFound();
    }
}
