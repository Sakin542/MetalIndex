<?php

namespace Tests\Feature\Sampling;

use App\Models\SamplingPlan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Projects\ProjectTestCase;

abstract class SamplingTestCase extends ProjectTestCase
{
    /** About 10.2 km by 11.1 km near Dhaka. */
    protected const WEST = 90.3;

    protected const SOUTH = 23.7;

    /** @return array<string, mixed> A rectangle inside the area; 0 to 1 from west to east and south to north */
    protected static function box(float $x0 = 0, float $y0 = 0, float $x1 = 1, float $y1 = 1): array
    {
        [$w, $e, $s, $n] = [self::WEST + $x0 / 10, self::WEST + $x1 / 10, self::SOUTH + $y0 / 10, self::SOUTH + $y1 / 10];

        return ['type' => 'Polygon', 'coordinates' => [[[$w, $s], [$e, $s], [$e, $n], [$w, $n], [$w, $s]]]];
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function plan(array $values = [], ?User $by = null): array
    {
        $this->actAs($by ?? $this->manager);

        return $this->ask('POST', "{$this->path}/sampling-plans", [
            'name' => 'Baseline', 'sample_environment' => 'soil', 'method' => 'random', 'area_source' => 'drawn', 'area' => self::box(), 'settings' => ['count' => 10, 'seed' => 7], ...$values,
        ])->assertCreated()->json('data');
    }

    /** @param  list<string>  $confirm */
    protected function generate(int $plan, array $confirm = []): TestResponse
    {
        return $this->ask('POST', "/sampling-plans/{$plan}/generate", ['version' => $this->planVersion($plan), 'confirm' => $confirm]);
    }

    /** A plan with 10 accepted points. */
    protected function approved(array $values = []): int
    {
        $id = $this->plan($values)['id'];
        $this->generate($id)->assertOk();
        $this->ask('POST', "/sampling-plans/{$id}/points/decide", ['action' => 'accept'])->assertOk();
        $this->approve($id)->assertOk();

        return $id;
    }

    protected function approve(int $plan): TestResponse
    {
        return $this->ask('POST', "/sampling-plans/{$plan}/approve", ['version' => $this->planVersion($plan)]);
    }

    protected function planVersion(int $plan): int
    {
        return SamplingPlan::query()->findOrFail($plan)->version;
    }

    /** @return list<array<string, mixed>> */
    protected function points(int $plan): array
    {
        return $this->ask('GET', "/sampling-plans/{$plan}/points?per_page=100")->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $values  @return list<array<string, mixed>> */
    protected function visits(int $plan, array $values = []): array
    {
        return $this->ask('POST', "/sampling-plans/{$plan}/visits", ['start_date' => '2026-06-10', 'end_date' => '2026-06-11', ...$values])->assertCreated()->json('data');
    }

    protected function timezone(string $zone): void
    {
        $this->org->settings()->updateOrCreate(['key' => 'timezone'], ['value' => $zone]);
        Cache::flush();
    }
}
