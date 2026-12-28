<?php

namespace App\Services\Sampling;

use App\Enums\PointOrigin;
use App\Enums\SamplingMethod;
use App\Enums\SamplingPlanStatus;
use App\Exceptions\ApiException;
use App\Exceptions\GenerationCancelled;
use App\Http\Responses\ApiResponse;
use App\Jobs\GeneratePlanPoints;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingPlanRun;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sampling\Generator;
use App\Support\Sampling\PlanSettings;
use App\Support\Sites\Coordinate;
use Illuminate\Http\Exceptions\HttpResponseException;
use Throwable;

/** Makes the points of a draft, at once or as a queued job, and saves what is needed to make them again. */
class PlanGeneration
{
    /** Plans with more points than this are made by the queue. */
    public const AT_ONCE = 1000;

    /** A job that says nothing for so long was lost, e.g. because the worker was stopped. */
    private const LOST_AFTER_MINUTES = 15;

    public function __construct(private readonly ProjectHistory $history) {}

    /** Everything the generator needs. @param  array<string, mixed>|null  $settings  Instead of the saved ones */
    public static function input(SamplingPlan $plan, ?array $settings = null): array
    {
        return [
            'method' => $plan->method->value, 'settings' => $settings ?? $plan->settings, 'area' => $plan->area, 'line' => $plan->method === SamplingMethod::Line ? $plan->line : null,
            'exclusions' => $plan->exclusions->pluck('geometry')->all(),
            'strata' => $plan->method === SamplingMethod::Stratified ? $plan->strata->map(fn ($zone) => ['name' => $zone->name, 'weight' => $zone->weight, 'geometry' => $zone->geometry])->all() : [],
        ];
    }

    /** The same for the same input, whatever order or notation of numbers the database gives back. */
    public static function hash(array $input): string
    {
        $sorted = function (mixed $value) use (&$sorted): mixed {
            if (! is_array($value)) {
                return is_int($value) || is_float($value) ? (float) $value : $value;
            }
            array_is_list($value) || ksort($value);

            return array_map($sorted, $value);
        };

        return hash('sha256', json_encode($sorted($input), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** Whether the saved points no longer follow from the area, zones and settings of the plan. */
    public static function outdated(SamplingPlan $plan): bool
    {
        $hash = $plan->pointsRun()->value('input_hash');

        return $plan->method !== SamplingMethod::Manual && $hash !== null && $hash !== self::hash(self::input($plan->load(['strata', 'exclusions'])));
    }

    /**
     * What is known before points are made. For grids the number of points they give too.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array<string, mixed>
     */
    public static function check(SamplingPlan $plan, ?array $settings = null): array
    {
        $settings = PlanSettings::clean($plan->method, $settings ?? $plan->settings);
        if (($settings['start'] ?? null) !== 'fixed' && ! isset($settings['start_point'])) {
            $settings['seed'] ??= 0;
        }
        $input = self::input($plan, $settings);
        $found = Generator::check($input);
        $found['preview'] = null;
        $counted = ($settings['by'] ?? null) === 'count' ? isset($settings['count']) || $plan->target_points !== null : isset($settings['spacing']);
        if (in_array($plan->method, [SamplingMethod::Grid, SamplingMethod::Line], true) && $counted) {
            try {
                ['points' => $points, 'summary' => $summary] = Generator::run([...$input, 'settings' => PlanSettings::complete($plan->method, $settings, $plan->target_points)]);
                $found['preview'] = ['points' => count($points), 'spacing' => $summary['spacing'], 'notes' => $summary['notes']];
            } catch (ApiException $e) {
                $found['warnings'][] = $e->getMessage();
            }
        }

        return $found;
    }

    /** @param  list<string>  $confirmed  points, strata */
    public function start(User $actor, SamplingPlan $plan, int $version, array $confirmed): SamplingPlanRun
    {
        $run = ProjectTransaction::run($actor, $plan->project, 'update', function (Project $project, SamplingPlan $plan) use ($actor, $version, $confirmed) {
            PlanService::requireDraft($plan);
            $plan->requireVersion($version);
            $plan->method !== SamplingMethod::Manual || throw ApiException::unprocessable('In a manual plan you add every point by hand. There is nothing to generate.');
            $this->closeLostRuns($plan);
            $plan->runs()->whereIn('status', ['queued', 'running'])->exists() && throw ApiException::conflict('Points are already being generated for this plan.');

            $plan->settings = PlanSettings::complete($plan->method, $plan->settings, $plan->target_points);
            $plan->isDirty('settings') && $plan->save();
            $input = self::input($plan);
            $check = Generator::check($input);
            if ($plan->method === SamplingMethod::Stratified) {
                $plan->strata->isEmpty() && throw ApiException::unprocessable('Draw or upload at least one stratum first.');
                if (! in_array('strata', $confirmed, true) && ($check['overlap_km2'] > 0 || $check['uncovered_km2'] > 0)) {
                    self::ask('strata', 'Some strata overlap, or a part of the area has no stratum. Look at both on the map first.', ['overlap_km2' => $check['overlap_km2'], 'uncovered_km2' => $check['uncovered_km2']]);
                }
            }
            $points = $plan->points()->count();
            $points > 0 && ! in_array('points', $confirmed, true) && self::ask('points', "The {$points} points of this plan, your decisions about them and the points chosen for its visits will be replaced.", ['points' => $points]);

            return $plan->runs()->save(new SamplingPlanRun([
                'status' => 'queued', 'algorithm_version' => Generator::VERSION, 'input' => $input, 'input_hash' => self::hash($input), 'started_by' => $actor->getKey(),
                'summary' => ['expected' => self::expected($plan->method, $plan->settings, $check)],
            ]));
        }, $plan);

        $run->summary['expected'] > self::AT_ONCE ? GeneratePlanPoints::dispatch($run->id) : $this->execute($run, sync: true);

        return $run->refresh();
    }

    /** @param  bool  $sync  In the request of the person, who then gets the error directly */
    public function execute(SamplingPlanRun $run, bool $sync = false): void
    {
        $claimed = SamplingPlanRun::query()->whereKey($run->id)->where('status', 'queued')->update(['status' => 'running', 'updated_at' => now()]);
        if ($claimed === 0) {
            return; // cancelled before it began
        }
        $run->loadMissing('plan.project');
        $last = microtime(true);
        $tick = function (float $done) use ($run, &$last) {
            if (microtime(true) - $last < 0.5) {
                return;
            }
            $last = microtime(true);
            // 0 rows: somebody cancelled it.
            SamplingPlanRun::query()->whereKey($run->id)->where('status', 'running')->update(['progress' => min(99, (int) (100 * $done)), 'updated_at' => now()]) > 0 || throw new GenerationCancelled;
        };

        try {
            $result = Generator::run($run->input, $tick);
            $this->save($run, $result);
        } catch (GenerationCancelled) {
            return;
        } catch (Throwable $e) {
            $this->fail($run, $e);
            $sync && throw $e;
        }
    }

    public function fail(SamplingPlanRun $run, ?Throwable $e): void
    {
        $e instanceof ApiException || $e === null || report($e);
        SamplingPlanRun::query()->whereKey($run->id)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed', 'message' => mb_substr($e instanceof ApiException ? $e->getMessage() : 'Something went wrong while the points were made. Try again.', 0, 1000), 'finished_at' => now(),
        ]);
    }

    public function cancel(User $actor, SamplingPlan $plan): SamplingPlanRun
    {
        return ProjectTransaction::run($actor, $plan->project, 'update', function (Project $project, SamplingPlan $plan) {
            $run = $plan->runs()->whereIn('status', ['queued', 'running'])->latest('id')->first() ?? throw ApiException::conflict('Nothing is being generated for this plan.');
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);
            $this->history->add($plan, 'plan_generation_cancelled', "Stopped the generation of points for {$plan->name}");

            return $run;
        }, $plan);
    }

    /** @param  array{points: list<array>, summary: array}  $result */
    private function save(SamplingPlanRun $run, array $result): void
    {
        $actor = User::query()->findOrFail($run->started_by);
        // The right is checked again: the plan may have been approved, or the person removed, in the meantime.
        ProjectTransaction::run($actor, $run->plan->project, 'update', function (Project $project, SamplingPlan $plan) use ($run, $result, $actor) {
            SamplingPlanRun::query()->whereKey($run->id)->lockForUpdate()->value('status') === 'running' || throw new GenerationCancelled;
            $plan->status === SamplingPlanStatus::Draft && self::hash(self::input($plan)) === $run->input_hash || throw ApiException::conflict('The plan was changed while its points were made. Generate them again.');

            PlanService::removePoints($plan);
            $digits = max(3, strlen((string) count($result['points'])));
            SamplingPlanPoint::insertFor($plan, array_map(fn (array $point, int $i) => [
                'label' => 'P'.str_pad((string) ($i + 1), $digits, '0', STR_PAD_LEFT), 'stratum' => $point['stratum'], 'reason' => $point['reason'], 'origin' => PointOrigin::Generated->value,
                'latitude' => $lat = Coordinate::format($point['latitude']), 'longitude' => $lng = Coordinate::format($point['longitude']), 'original_latitude' => $lat, 'original_longitude' => $lng,
            ], $result['points'], array_keys($result['points'])));
            $count = count($result['points']);
            $run->update(['status' => 'done', 'progress' => 100, 'summary' => $result['summary'], 'points_count' => $count, 'finished_at' => now()]);
            $settings = $run->input['settings'];
            $this->history->add($plan, 'plan_generated', "Generated {$count} points for {$plan->name} with {$plan->method->sentence()}", null, array_filter([
                'points' => $count, 'seed' => $settings['seed'] ?? null, 'spacing' => isset($result['summary']['spacing']) ? round($result['summary']['spacing'], 1).' m' : null, 'algorithm' => $run->algorithm_version,
            ], fn ($value) => $value !== null), actor: $actor);
        }, $run->plan);
    }

    private function closeLostRuns(SamplingPlan $plan): void
    {
        $plan->runs()->whereIn('status', ['queued', 'running'])->where('updated_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES))->get()
            ->each->update(['status' => 'failed', 'message' => 'The generation stopped without an answer.', 'finished_at' => now()]);
    }

    /** About how many points this will be. @param  array<string, mixed>  $settings  @param  array<string, mixed>  $check */
    private static function expected(SamplingMethod $method, array $settings, array $check): int
    {
        return (int) match (true) {
            isset($settings['count']) && ($settings['by'] ?? 'count') === 'count' => $settings['count'],
            $method === SamplingMethod::Line => $check['line_km'] * 1000 / $settings['spacing'],
            default => min(1e6, ($check['area']['usable_km2'] ?? 0) * 1e6 / ($settings['spacing'] ** 2 * ($settings['pattern'] === 'triangular' ? sqrt(3) / 2 : 1))),
        };
    }

    /** @param  array<string, mixed>  $data */
    private static function ask(string $about, string $message, array $data): never
    {
        throw new HttpResponseException(ApiResponse::error($message, 409, code: "confirm_{$about}", data: $data));
    }
}
