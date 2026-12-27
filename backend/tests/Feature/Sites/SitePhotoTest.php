<?php

namespace Tests\Feature\Sites;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\SamplingSite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class SitePhotoTest extends SiteTestCase
{
    private SamplingSite $place;

    private string $at;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->place = $this->site(['latitude' => 23.7, 'longitude' => 90.4]);
        $this->at = "/sites/{$this->place->id}/photos";
        $this->actAs($this->researcher);
    }

    /** A JPEG as a phone writes it: place, time, camera and orientation 6 (turn it clockwise). */
    private function phonePhoto(int $degreesNorth = 23, int $width = 60, int $height = 40): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, imagecolorallocate($image, 255, 0, 0)); // the left half is red
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        // TIFF, little endian. Values longer than 4 bytes stand behind the directories.
        $entry = fn (int $tag, int $type, int $count, string $value) => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
        [$make, $taken] = ["SecretPhone\0", "2026:05:01 10:00:00\0"];
        $rationals = fn (int $a, int $b, int $c) => pack('V6', $a, 1, $b, 1, $c, 1);
        $ifd0 = 8;
        $exif = $ifd0 + 2 + 4 * 12 + 4;
        $gps = $exif + 2 + 12 + 4;
        $data = $gps + 2 + 4 * 12 + 4;
        $tiff = "II*\0".pack('V', $ifd0)
            .pack('v', 4).$entry(0x010F, 2, strlen($make), pack('V', $data)).$entry(0x0112, 3, 1, pack('v', 6)).$entry(0x8769, 4, 1, pack('V', $exif)).$entry(0x8825, 4, 1, pack('V', $gps)).pack('V', 0)
            .pack('v', 1).$entry(0x9003, 2, strlen($taken), pack('V', $data + strlen($make))).pack('V', 0)
            .pack('v', 4).$entry(1, 2, 2, "N\0").$entry(2, 5, 3, pack('V', $data + strlen($make.$taken))).$entry(3, 2, 2, "E\0").$entry(4, 5, 3, pack('V', $data + strlen($make.$taken) + 24)).pack('V', 0)
            .$make.$taken.$rationals($degreesNorth, 42, 0).$rationals(90, 24, 0);
        $body = "Exif\0\0".$tiff;

        return UploadedFile::fake()->createWithContent('IMG_1.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($body) + 2).$body.substr($jpeg, 2));
    }

    private function add(?UploadedFile $file = null, array $values = []): \Illuminate\Testing\TestResponse
    {
        return $this->ask('POST', $this->at, ['photo' => $file ?? UploadedFile::fake()->image('site.jpg', 40, 30), ...$values]);
    }

    public function test_hidden_details_are_read_and_then_removed(): void
    {
        $original = $this->phonePhoto();
        $this->assertSame('SecretPhone', exif_read_data($original->getRealPath())['Make']);

        $photo = $this->add($original, ['caption' => 'Outfall', 'direction' => 'north'])->assertCreated()->json('data');
        $this->assertSame(['Outfall', 'north', '2026-05-01', true, false], [$photo['caption'], $photo['direction'], $photo['taken_on'], $photo['is_cover'], $photo['far']]);
        $this->assertSame(0, $photo['distance_m']);

        foreach (['', '?download=1', '?size=thumb'] as $query) {
            $response = $this->ask('GET', "{$this->at}/{$photo['id']}/image{$query}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $content = $response->streamedContent();
            $this->assertStringNotContainsString('SecretPhone', $content);
            $this->assertStringNotContainsString('Exif', $content);
            // Turned the way the camera was held: 60 x 40 stands upright, the red half is on top.
            $image = imagecreatefromstring($content);
            $this->assertSame([40, 60], [imagesx($image), imagesy($image)]);
            $this->assertGreaterThan(200, imagecolorsforindex($image, imagecolorat($image, 20, 10))['red']);
            $this->assertLessThan(60, imagecolorsforindex($image, imagecolorat($image, 20, 50))['red']);
        }
        // Not in the answers or the history either.
        $this->assertStringNotContainsString('SecretPhone', $this->ask('GET', $this->at)->content().$this->ask('GET', "/sites/{$this->place->id}/history")->content());
    }

    public function test_a_photo_from_far_away_is_pointed_out(): void
    {
        $this->add($this->phonePhoto(24))->assertCreated()->assertJsonPath('data.far', true)->assertJsonPath('data.distance_m', 111195);
        $this->add()->assertCreated()->assertJsonPath('data.far', false)->assertJsonPath('data.distance_m', null);
    }

    public function test_only_real_pictures_of_a_reasonable_size_are_accepted(): void
    {
        $fakes = [
            'a page' => UploadedFile::fake()->createWithContent('a.jpg', '<html><script>alert(1)</script></html>'),
            'only the first bytes of a picture' => UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00<?php echo 1;"),
            'drawing with scripts' => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            'other format' => UploadedFile::fake()->image('a.gif'),
            'picture with the name of a program' => UploadedFile::fake()->image('a.jpg')->move(sys_get_temp_dir(), $name = uniqid().'.php') ? new UploadedFile(sys_get_temp_dir().'/'.$name, 'a.php', null, null, true) : null,
            'more than 10 MB' => UploadedFile::fake()->image('a.jpg')->size(10241),
        ];
        foreach ($fakes as $what => $file) {
            $this->assertSame(422, $this->add($file)->status(), $what);
        }
        @unlink(sys_get_temp_dir().'/'.$name);
        $this->ask('POST', $this->at)->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->add(UploadedFile::fake()->image('a.jpg')->size(10240))->assertCreated();
        foreach (['png', 'webp'] as $type) {
            $this->add(UploadedFile::fake()->image("a.{$type}", 900, 600))->assertCreated()->assertJsonPath('data.name', "a.{$type}");
        }
        $thumbnail = imagecreatefromstring($this->ask('GET', "{$this->at}/".Attachment::query()->max('id').'/image?size=thumb')->streamedContent());
        $this->assertSame([480, 320], [imagesx($thumbnail), imagesy($thumbnail)]);
    }

    public function test_a_site_without_uploads_has_no_photos_anywhere(): void
    {
        $this->ask('GET', $this->at)->assertOk()->assertJsonPath('data', []);
        $this->ask('GET', "/sites/{$this->place->id}")->assertJsonPath('data.cover', null)->assertJsonPath('data.photos_count', 0);
        $this->ask('GET', '/sites/points')->assertJsonPath('data.0.cover', null)->assertJsonStructure(['data' => [['cover']]]);
        // The example photos of the frontend are not part of the API or its exports.
        $this->assertStringNotContainsString('site-types', $this->ask('GET', '/sites/export?format=geojson')->assertOk()->streamedContent());

        $id = $this->add(null, ['caption' => 'Outfall'])->json('data.id');
        $this->ask('GET', '/sites/points')->assertJsonPath('data.0.cover', ['id' => $id, 'caption' => 'Outfall']);
    }

    public function test_twenty_photos_and_one_cover(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $ids[] = $this->add()->assertCreated()->json('data.id');
        }
        $files = count(Storage::disk('local')->allFiles());
        $this->add()->assertConflict();
        $this->assertCount($files, Storage::disk('local')->allFiles());

        $covers = fn () => Attachment::query()->where('is_cover', true)->pluck('id')->all();
        $this->assertSame([$ids[0]], $covers());
        $this->ask('PUT', "{$this->at}/{$ids[4]}", ['is_cover' => true, 'caption' => 'Bridge'])->assertOk()->assertJsonPath('data.caption', 'Bridge');
        $this->assertSame([$ids[4]], $covers());
        $this->ask('GET', "/sites/{$this->place->id}")->assertJsonPath('data.cover', ['id' => $ids[4], 'caption' => 'Bridge'])->assertJsonPath('data.photos_count', 20);

        $this->ask('DELETE', "{$this->at}/{$ids[4]}")->assertOk();
        $this->assertSame([$ids[0]], $covers());
        $this->assertCount($files - 2, Storage::disk('local')->allFiles());
    }

    public function test_who_can_remove_a_photo(): void
    {
        $colleague = $this->newcomer($this->user(UserRole::Researcher));
        $this->project->members()->attach($colleague->id, ['member_role' => 'researcher']);
        [$first, $second] = [$this->add()->json('data.id'), $this->add()->json('data.id')];

        $this->actAs($colleague);
        $this->ask('DELETE', "{$this->at}/{$first}")->assertForbidden();
        $this->ask('DELETE', "/attachments/{$first}")->assertNotFound(); // photos have their own rules
        $this->ask('GET', $this->at)->assertJsonPath('data.0.can', ['update' => true, 'delete' => false]);
        $this->actAs($this->manager);
        $this->ask('DELETE', "{$this->at}/{$first}")->assertOk();
        $this->actAs($this->viewer);
        $this->ask('GET', "{$this->at}/{$second}/image")->assertOk();
        $this->ask('PUT', "{$this->at}/{$second}", ['caption' => 'x'])->assertForbidden();
    }

    public function test_deleting_a_site_removes_its_photos_notes_and_depths(): void
    {
        $this->add()->assertCreated();
        $this->ask('POST', "/sites/{$this->place->id}/notes", ['category' => 'general', 'body' => 'x'])->assertCreated();
        $this->ask('PUT', "/sites/{$this->place->id}/depths", ['version' => 1, 'depths' => [['measured_from' => 'water', 'min_depth' => 0, 'max_depth' => 1, 'unit' => 'm']]])->assertOk();
        $this->actAs($this->manager);
        $this->ask('DELETE', "/sites/{$this->place->id}", ['code' => $this->place->site_code])->assertOk();

        $this->assertSame([], Storage::disk('local')->allFiles());
        foreach (['sampling_sites', 'site_notes', 'site_depths', 'attachments'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_pictures_are_not_added_as_files_where_their_details_would_stay(): void
    {
        $this->ask('POST', '/attachments', ['type' => 'sampling_site', 'id' => $this->place->id, 'file' => $this->phonePhoto()])->assertUnprocessable();
        $this->ask('POST', '/attachments', ['type' => 'sampling_site', 'id' => $this->place->id, 'file' => UploadedFile::fake()->createWithContent('list.csv', "a,b\n1,2")])->assertCreated();
        $this->add();
        $this->ask('GET', "/attachments?type=sampling_site&id={$this->place->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'list.csv');
        $this->ask('GET', $this->at)->assertJsonCount(1, 'data');
    }
}
