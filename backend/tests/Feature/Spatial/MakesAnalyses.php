<?php

namespace Tests\Feature\Spatial;

use App\Events\SpatialAnalysisChanged;
use App\Models\HeavyMetal;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SpatialAnalysis;
use App\Models\User;
use App\Services\Spatial\LiveChannels;
use App\Services\Spatial\LiveUpdates;
use Illuminate\Support\Facades\Event;

/** Groundwater sites on a small grid. All numbers are made up for the tests. */
trait MakesAnalyses
{
    /** @var list<SamplingSite> */
    protected array $wells = [];

    protected static function metal(string $symbol = 'As'): int
    {
        return HeavyMetal::query()->where('symbol', $symbol)->value('id');
    }

    /** $count wells, 500 m apart, five in a row, with the values 1, 2, 3 ... (or those given) mg/L. @param  list<float>|null  $values */
    protected function wells(int $count, ?array $values = null, array $sample = [], array $result = []): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->wells[$i] = $this->site(['latitude' => 23.75 + intdiv($i, 5) * 0.0045, 'longitude' => 90.40 + ($i % 5) * 0.005, 'site_name' => "Well {$i}"]);
            $this->measured($this->wells[$i], $values[$i] ?? $i + 1, $sample, $result);
        }
    }

    protected function measured(SamplingSite $site, ?float $value, array $sample = [], array $result = []): Sample
    {
        $made = $this->sample(['sampling_site_id' => $site->id, 'sample_type' => 'groundwater', 'collection_date' => '2026-01-10', 'sample_depth' => null, ...$sample]);
        $this->results($made, ['As' => $value], 'mg/L', $result);

        return $made;
    }

    /** @return array<string, mixed> */
    protected static function filters(array $filters = []): array
    {
        return ['environment' => 'groundwater', 'metal_id' => self::metal(), 'accepted' => ['fraction', 'methods'], ...$filters];
    }

    /** Created through the API as the manager; the test queue calculates it at once. */
    protected function analysis(string $kind = 'distribution', array $settings = [], array $filters = [], ?User $as = null): SpatialAnalysis
    {
        $this->actingAs($as ?? $this->manager);
        $id = $this->ask('POST', "{$this->path}/spatial-analyses", ['name' => ucfirst($kind), 'kind' => $kind, 'filters' => self::filters($filters), 'settings' => $settings, 'seed' => 7])->assertSuccessful()->json('data.id');

        return SpatialAnalysis::query()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    protected function answer(SpatialAnalysis $analysis, ?int $version = null): array
    {
        return $this->ask('GET', "/spatial-analyses/{$analysis->id}/result".($version === null ? '' : "?version={$version}"))->assertOk()->json('data');
    }

    /** The people in $listening have the page open. */
    protected function live(User ...$listening): void
    {
        Event::fake([SpatialAnalysisChanged::class]);
        $this->app->forgetInstance(LiveUpdates::class); // it holds the real channels
        $this->app->instance(LiveChannels::class, new class(array_map(fn (User $u) => $u->id, $listening)) extends LiveChannels
        {
            public function __construct(private readonly array $ids) {}

            protected function listening(string $prefix): array
            {
                return $this->ids;
            }
        });
    }
}
