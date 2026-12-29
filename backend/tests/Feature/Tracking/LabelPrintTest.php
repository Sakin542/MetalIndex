<?php

namespace Tests\Feature\Tracking;

use App\Models\LabelBatch;
use App\Support\Tracking\LabelLayout;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

/** Prints real labels and reads them back with a decoder. */
class LabelPrintTest extends TrackingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['metalindex.frontend_url' => 'https://metalindex.example.org']);
    }

    /** @return array<int, array<string, mixed>> */
    private function read(string $file): array
    {
        $process = new Process([config('spatial.python'), '-X', 'utf8', base_path('labels/tests/read_back.py')], input: $file);
        $process->run();
        str_contains($process->getErrorOutput(), 'ModuleNotFoundError') && $this->markTestSkipped('Install labels/requirements-dev.txt to read labels back.');
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        return json_decode($process->getOutput(), true);
    }

    /** @return array<string, array{array<string, mixed>, float, float}> settings, page width and height */
    public static function sizes(): array
    {
        $cases = [];
        foreach (LabelLayout::SYMBOLS as $symbols) {
            $cases["small {$symbols}"] = [['size' => 'small', 'symbols' => $symbols], 50, 25];
            $cases["bottle {$symbols}"] = [['size' => 'bottle', 'symbols' => $symbols], 100, 50];
            $cases["a4 {$symbols}"] = [['size' => 'a4', 'symbols' => $symbols, 'start' => 20], 210, 297];
            $cases["custom {$symbols}"] = [['size' => 'custom', 'width' => 60, 'height' => 80.5, 'symbols' => $symbols], 60, 80.5];
        }

        return $cases;
    }

    /** @param  array<string, mixed>  $settings */
    #[DataProvider('sizes')]
    public function test_codes_can_be_read_and_text_never_covers_them(array $settings, float $width, float $height): void
    {
        $ids = $this->bottles(3);
        // The longest that fits into the database, with Bangla.
        $this->box1($ids[1])->sample->forceFill(['sample_code' => 'BURIGANGA-RIVER-DHAKA-2026-GROUNDWATER-000123'])->saveQuietly();
        $this->box1($ids[1])->forceFill(['preservation_method' => 'acidified', 'preservation_chemical' => 'নাইট্রিক অ্যাসিড দিয়ে সংরক্ষণ করা হয়েছে এবং ঠান্ডা জায়গায় রাখা হয়েছে'])->saveQuietly();
        $id = $this->labels(['container_ids' => $ids, 'fields' => LabelLayout::FIELDS, ...$settings])->assertAccepted()->assertJsonPath('data.status', 'completed')->json('data.id');
        $pages = $this->read(Storage::disk('local')->get(LabelBatch::query()->findOrFail($id)->file_path));

        $this->assertCount($settings['size'] === 'a4' ? 2 : 3, $pages);
        $seen = [];
        foreach ($pages as $page) {
            $this->assertEqualsWithDelta([$width, $height], [$page['width'], $page['height']], 0.05);
            $this->assertNotEmpty($page['texts']);
            foreach ($page['codes'] as $code) {
                $seen[] = [str_replace(' ', '', $code['format']), $code['text']];
                foreach ($page['texts'] as $text) {
                    $apart = $text[0] >= $code['box'][2] - 0.1 || $text[2] <= $code['box'][0] + 0.1 || $text[1] >= $code['box'][3] - 0.1 || $text[3] <= $code['box'][1] + 0.1;
                    $this->assertTrue($apart, json_encode([$code, $text]));
                    $this->assertGreaterThanOrEqual(-0.05, min($text));
                    $this->assertLessThanOrEqual($width + 0.05, $text[2]);
                    $this->assertLessThanOrEqual($height + 0.05, $text[3]);
                }
            }
        }
        $want = [];
        foreach ($ids as $container) {
            $code = $this->code($container)->code;
            $settings['symbols'] === 'barcode' || $want[] = ['QRCode', "https://metalindex.example.org/s/{$code}"];
            $settings['symbols'] === 'qr' || $want[] = ['Code128', $code];
        }
        $this->assertEqualsCanonicalizing($want, $seen);
    }

    public function test_labels_start_at_the_first_free_place_of_a_sheet(): void
    {
        $ids = $this->bottles(2);
        $id = $this->labels(['container_ids' => $ids, 'size' => 'a4', 'start' => 21])->json('data.id');
        $pages = $this->read(Storage::disk('local')->get(LabelBatch::query()->findOrFail($id)->file_path));
        $corner = fn (int $page) => $pages[$page]['codes'][0]['box'];
        // Place 21 is the third column of the seventh row, then place 1 of the next sheet. The QR code starts inside the label.
        [$x, $y] = [7.25 + 2 * 66, 15.15 + 6 * 38.1];
        $this->assertEqualsWithDelta($x, $corner(0)[0], 8);
        $this->assertGreaterThan($x, $corner(0)[0]);
        $this->assertGreaterThan($y, $corner(0)[1]);
        $this->assertLessThan($y + 38.1, $corner(0)[3]);
        $this->assertEqualsWithDelta([$corner(0)[0] - 132, $corner(0)[1] - 6 * 38.1], array_slice($corner(1), 0, 2), 0.2);
    }

    public function test_downloaded_codes_can_be_read(): void
    {
        $code = $this->code($this->bottles()[0]);
        foreach (['qr' => $code->code, 'barcode' => $code->code] as $symbol => $text) {
            $png = $this->ask('GET', "/codes/{$code->id}/image?symbol={$symbol}&format=png")->assertOk()->getContent();
            $this->assertStringEndsWith($text, $this->read($png)[0]['text']);
            $this->assertStringContainsString('<svg', $this->ask('GET', "/codes/{$code->id}/image?symbol={$symbol}&format=svg")->assertOk()->getContent());
        }
        $this->assertStringStartsWith('%PDF', $this->ask('GET', "{$this->path}/labels/test-page?size=a4&symbols=qr&fields[]=type")->assertOk()->getContent());
    }
}
