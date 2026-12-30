<?php

namespace Tests\Feature\Field;

use App\Events\FieldChanged;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Field\FieldChecks;
use App\Services\Field\FieldSignatures;
use App\Support\Field\FieldText;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tracking\TrackingTestCase;
use Throwable;

/**
 * A visit from 14 to 16 June 2026 to two sites of a plan for water. Its team is the
 * researcher. It is 15 June, 10:00 UTC (16:00 in Dhaka).
 */
abstract class FieldTestCase extends TrackingTestCase
{
    protected int $planId;

    protected int $visitId;

    /** @var list<SamplingSite> */
    protected array $sites;

    /** The phone of the researcher. */
    protected string $phone;

    /** @var array<string, mixed>|null */
    protected ?array $requirements = null;

    protected int $siteCount = 2;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // A record that cannot be saved is answered, not thrown: say here what it was.
        $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) {
            fwrite(STDERR, "\n".get_class($e).": {$e->getMessage()} at {$e->getFile()}:{$e->getLine()}\n");
        });
        $this->phone = (string) Str::uuid();
        $this->planId = $this->approved(['sample_environment' => 'water', 'field_requirements' => $this->requirements, 'settings' => ['count' => max(10, $this->siteCount), 'seed' => 7]]);
        $this->ask('POST', "/sampling-plans/{$this->planId}/create-sites", ['site_type' => 'river'])->assertSuccessful();
        $points = array_slice(array_column($this->points($this->planId), 'id'), 0, $this->siteCount);
        $this->visitId = $this->visits($this->planId, ['start_date' => '2026-06-14', 'end_date' => '2026-06-16', 'members' => [$this->researcher->id], 'leader_id' => $this->researcher->id, 'point_ids' => $points, 'equipment' => ['GPS', 'Cooler']])[0]['id'];
        $this->sites = FieldChecks::sites($this->visit())->all();
        $this->actAs($this->researcher);
    }

    protected function visit(): SamplingVisit
    {
        return SamplingVisit::query()->findOrFail($this->visitId);
    }

    protected function setting(string $key, mixed $value): void
    {
        $this->org->settings()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::flush();
        $this->fresh();
    }

    protected function package(?string $phone = null): TestResponse
    {
        return $this->ask('GET', "/visits/{$this->visitId}/offline-package?device=".($phone ?? $this->phone));
    }

    /** One record as a phone sends it. @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function item(string $kind, array $values, ?string $uuid = null, array $more = []): array
    {
        return ['key' => (string) Str::uuid(), 'uuid' => $uuid ?? (string) Str::uuid(), 'kind' => $kind, 'visit_id' => $this->visitId, 'recorded_at' => now()->toIso8601String(), 'values' => $values, ...$more];
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function water(array $values = [], ?string $uuid = null): array
    {
        $site = $this->sites[0];

        return $this->item('sample', array_filter([
            'sampling_site_id' => "#{$site->id}", 'sample_type' => 'surface_water', 'status' => 'collected', 'collection_date' => '2026-06-15', 'collection_time' => '15:30', 'collected_timezone' => 'Asia/Dhaka',
            'collected_by' => $this->researcher->id, 'depth_top' => 0.5, 'depth_unit' => 'm', 'is_filtered' => false,
            'latitude' => (float) $site->latitude, 'longitude' => (float) $site->longitude, 'gps_accuracy' => 5, 'gps_source' => 'gps', 'gps_captured_at' => '2026-06-15T09:30:00Z',
            'containers' => [['ref' => (string) Str::uuid(), 'type' => 'hdpe_bottle', 'amount' => 500, 'unit' => 'mL']], ...$values,
        ], fn ($v) => $v !== null), $uuid);
    }

    /** @param  list<array<string, mixed>>  $items  @param  list<array<string, mixed>>  $visits */
    protected function sync(array $items, array $visits = [], ?string $phone = null): TestResponse
    {
        return $this->ask('POST', '/sync/batch', ['device' => $phone ?? $this->phone, 'sent_at' => now()->toIso8601String(), 'items' => $items, 'visits' => $visits]);
    }

    /** @return array<string, mixed> The answer for one record */
    protected function send(array $item, ?string $phone = null): array
    {
        return $this->sync([$item], [], $phone)->assertOk()->json('data.results.0');
    }

    /** @return array<string, mixed> */
    protected function saved(array $item): array
    {
        $answer = $this->send($item);
        $this->assertSame('saved', $answer['status'], json_encode($answer));

        return $answer;
    }

    protected function start(): void
    {
        $this->saved($this->item('visit', ['action' => 'start', 'at' => '2026-06-15T09:00:00Z']));
    }

    /** Both sites done with a sample each, and the visit finished. */
    protected function finished(): void
    {
        $this->start();
        foreach ($this->sites as $i => $site) {
            $this->saved($this->water(['sampling_site_id' => "#{$site->id}", 'latitude' => (float) $site->latitude, 'longitude' => (float) $site->longitude, 'field_code' => "F{$i}"]));
            $this->saved($this->item('site_status', ['site' => "#{$site->id}", 'status' => 'done']));
        }
        $answer = $this->send($this->item('finish', ['at' => '2026-06-15T09:55:00Z']));
        $this->assertSame('saved', $answer['status'], json_encode($answer));
    }

    protected function picture(): string
    {
        $image = imagecreatetruecolor(60, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 5, 5, 50, 20, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function signature(array $values = [], ?string $uuid = null): array
    {
        return $this->item('signature', ['role' => 'collector', 'printed_name' => 'R. Researcher', 'method' => 'drawn', 'image' => $this->picture(), 'consent' => true, 'signed_at' => '2026-06-15T09:58:00Z',
            'fingerprint' => FieldText::fingerprint(app(FieldSignatures::class)->record($this->visit())), ...$values], $uuid);
    }

    protected function signed(): void
    {
        $this->finished();
        $this->saved($this->signature());
    }

    protected function sampleOf(string $uuid): Sample
    {
        return Sample::query()->where('field_uuid', $uuid)->firstOrFail();
    }

    protected function live(User ...$listening): void
    {
        parent::live(...$listening);
        Event::fake([FieldChanged::class]);
    }

    /** @return list<array{array<string, mixed>, list<int>}> */
    protected function told(): array
    {
        return Event::dispatched(FieldChanged::class)->map(fn (array $args) => [$args[0]->broadcastWith(), array_map(fn ($c) => (int) substr(strrchr((string) $c, '.'), 1), $args[0]->broadcastOn())])->values()->all();
    }
}
