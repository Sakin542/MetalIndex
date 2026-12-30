<?php

namespace Tests\Feature\Field;

use App\Models\Attachment;
use App\Models\Sample;
use Closure;

/** A visit with 100 samples and 200 photos. The times go to the output; the limits are wide, for slow computers. */
class LoadTest extends FieldTestCase
{
    public function test_a_large_visit(): void
    {
        $times = [];
        $time = function (string $what, Closure $do, float $limit) use (&$times): mixed {
            $from = microtime(true);
            $result = $do();
            $times[] = sprintf('%s %.2f s', $what, microtime(true) - $from);
            $this->assertLessThan($limit, microtime(true) - $from, $what);

            return $result;
        };
        $this->start();
        $items = array_map(fn (int $i) => $this->water(['unplanned_reason' => 'More', 'field_code' => "L{$i}", 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH'], ['parameter' => 'temperature', 'value' => 25, 'unit' => '°C']]]), range(1, 100));
        $time('100 samples in 2 requests', function () use ($items) {
            foreach (array_chunk($items, 50) as $part) {
                $results = $this->sync($part)->assertOk()->json('data.results');
                $this->assertSame(['saved'], array_values(array_unique(array_column($results, 'status'))));
            }
        }, 60);
        $this->assertSame(100, Sample::query()->count());

        $time('200 photos', function () use ($items) {
            foreach (range(0, 199) as $i) {
                $file = $this->photoFile($i);
                $item = $this->item('photo', ['size' => strlen($file), 'sha256' => hash('sha256', $file), 'name' => 'a.jpg', 'category' => 'label', 'source' => 'camera', 'captured_at' => '2026-06-15T09:40:00Z', 'sample' => $items[$i % 100]['uuid']]);
                $this->ask('POST', '/sync/photos', ['device' => $this->phone, ...$item])->assertSuccessful();
                $this->call('PATCH', "/api/v1/sync/photos/{$item['key']}?device={$this->phone}&offset=0", [], [], [], ['HTTP_X-Organization-Id' => $this->org->id, 'CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $file)->assertOk()->assertJsonPath('data.status', 'saved');
            }
        }, 300);
        $this->assertSame(200, Attachment::query()->count());

        $package = $time('offline package', fn () => $this->package()->assertOk(), 15);
        $times[] = round(strlen($package->getContent()) / 1024).' KB';
        $this->by($this->manager);
        $time('field record', fn () => $this->ask('GET', "/visits/{$this->visitId}/field-record")->assertOk()->assertJsonCount(200, 'data.photos'), 15);
        $time('field monitor', fn () => $this->ask('GET', "{$this->path}/field-monitor")->assertOk(), 15);
        fwrite(STDERR, "\nField load: ".implode(', ', $times)."\n");
    }

    private function photoFile(int $i): string
    {
        $image = imagecreatetruecolor(640, 480);
        imagefill($image, 0, 0, imagecolorallocate($image, $i, 120, 80));
        ob_start();
        imagejpeg($image);

        return ob_get_clean();
    }
}
