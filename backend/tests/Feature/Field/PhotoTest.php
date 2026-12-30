<?php

namespace Tests\Feature\Field;

use App\Models\Attachment;
use App\Models\FieldSyncRecord;
use App\Services\Field\FieldPhotos;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Photos arrive in pieces, go on where they stopped, and are cleaned like all others. */
class PhotoTest extends FieldTestCase
{
    private function jpeg(int $width = 200, int $height = 120): string
    {
        mt_srand(3);
        $image = imagecreatetruecolor($width, $height);
        for ($i = 0; $i < 400; $i++) {
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, 0xFFFFFF));
        }
        ob_start();
        imagejpeg($image, null, 95);

        return (string) ob_get_clean();
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function photo(string $file, array $values = [], ?string $uuid = null): array
    {
        return $this->item('photo', ['size' => strlen($file), 'sha256' => hash('sha256', $file), 'name' => 'IMG_1.jpg', 'category' => 'sampling_point', 'source' => 'camera', 'captured_at' => '2026-06-15T09:40:00Z', ...$values], $uuid);
    }

    private function begin(array $item): TestResponse
    {
        return $this->ask('POST', '/sync/photos', ['device' => $this->phone, ...$item]);
    }

    private function piece(string $key, int $offset, string $bytes): TestResponse
    {
        return $this->call('PATCH', "/api/v1/sync/photos/{$key}?device={$this->phone}&offset={$offset}", [], [], [], ['HTTP_X-Organization-Id' => $this->org->id, 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes);
    }

    /** @return array<string, mixed> */
    private function upload(string $file, array $item): array
    {
        $this->begin($item)->assertOk()->assertJsonPath('data.status', 'uploading');

        return $this->piece($item['key'], 0, $file)->assertOk()->json('data');
    }

    public function test_an_upload_goes_on_where_it_stopped(): void
    {
        $file = $this->jpeg();
        $item = $this->photo($file, ['site' => "#{$this->sites[0]->id}", 'caption' => "Bank\u{202E}", 'latitude' => 23.75, 'longitude' => 90.35, 'gps_accuracy' => 6]);
        $this->begin($item)->assertOk()->assertJsonPath('data.received', 0);
        $this->piece($item['key'], 0, substr($file, 0, 1000))->assertJsonPath('data.received', 1000);
        // The answer got lost: the same piece again is not added twice.
        $this->piece($item['key'], 0, substr($file, 0, 1000))->assertOk()->assertJsonPath('data.received', 1000);
        $this->begin($item)->assertJsonPath('data.received', 1000);
        $id = $this->piece($item['key'], 1000, substr($file, 1000))->assertOk()->assertJsonPath('data.status', 'saved')->json('data.id');
        $this->begin($item)->assertJsonPath('data.status', 'saved')->assertJsonPath('data.id', $id);
        $photo = Attachment::query()->findOrFail($id);
        $this->assertSame(['sampling_site', $this->visitId, 'sampling_point', 'camera', 'Bank', hash('sha256', $file)], [$photo->attachable_type, $photo->sampling_visit_id, $photo->field_category->value, $photo->photo_source, $photo->description, $photo->original_sha256]);
        $this->assertSame('2026-06-15 09:40:00', $photo->captured_at->utc()->toDateTimeString());
        $this->assertSame([], Storage::disk('local')->allFiles("organizations/{$this->org->id}/field-uploads"));
        $this->assertNull(FieldSyncRecord::query()->sole()->file_path);
        $this->ask('GET', "/visits/{$this->visitId}/photos/{$id}/image?size=thumb")->assertOk();
    }

    public function test_a_file_that_changed_on_the_way_starts_again(): void
    {
        $file = $this->jpeg();
        $item = $this->photo($file);
        $answer = $this->upload(strrev($file), $item);
        $this->assertSame(['uploading', 0], [$answer['status'], $answer['received']]);
        $this->assertSame('saved', $this->piece($item['key'], 0, $file)->json('data.status'));
    }

    public function test_what_is_no_photo_is_refused(): void
    {
        $text = '<?php echo 1; '.str_repeat('x', 500);
        $answer = $this->upload($text, $this->photo($text));
        $this->assertSame(['attention', 'invalid'], [$answer['status'], $answer['code']]);
        $this->assertSame(0, Attachment::query()->count());
        $this->begin($this->photo('x', ['size' => 11 * 1024 * 1024]))->assertUnprocessable();
        $file = $this->jpeg();
        $item = $this->photo($file);
        $this->begin($item)->assertOk();
        $this->piece($item['key'], 0, $file.'more')->assertUnprocessable();
        $this->piece((string) Str::uuid(), 0, $file)->assertNotFound();
        $this->piece($item['key'], 0, str_repeat('x', FieldPhotos::MAX_PIECE + 1))->assertUnprocessable();
        // Somebody else cannot add to it.
        $this->by($this->manager)->piece($item['key'], 0, $file)->assertNotFound();
    }

    public function test_a_photo_of_the_visit_and_of_a_sample(): void
    {
        $sample = (string) Str::uuid();
        $file = $this->jpeg();
        $early = $this->photo($file, ['sample' => $sample, 'category' => 'label']);
        $this->assertSame('parent_missing', $this->upload($file, $early)['code']);
        $this->saved($this->water([], $sample));
        // The file is still here, so only the question is asked again.
        $this->begin($early)->assertJsonPath('data.status', 'saved');
        $visit = $this->upload($file, $this->photo($file, ['category' => 'equipment', 'latitude' => 0, 'longitude' => 0]));
        $this->assertSame('saved', $visit['status']);
        $photo = Attachment::query()->findOrFail($visit['id']);
        $this->assertSame(['sampling_visit', null], [$photo->attachable_type, $photo->latitude]);
        $this->assertSame(['label', 'equipment'], array_column($this->ask('GET', "/visits/{$this->visitId}/field-record")->json('data.photos'), 'category'));
        $this->ask('DELETE', "/visits/{$this->visitId}/photos/{$photo->id}")->assertOk();
        $this->assertSame(1, $this->visit()->fieldPhotos()->count());
    }

    public function test_the_same_photo_sent_with_another_key(): void
    {
        $file = $this->jpeg();
        $item = $this->photo($file);
        $first = $this->upload($file, $item);
        $again = $this->upload($file, [...$item, 'key' => (string) Str::uuid()]);
        $this->assertSame([$first['id'], 1], [$again['id'], Attachment::query()->count()]);
    }
}
