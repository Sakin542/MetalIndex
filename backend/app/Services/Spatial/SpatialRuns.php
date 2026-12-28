<?php

namespace App\Services\Spatial;

use App\Exceptions\ApiException;
use App\Exceptions\SpatialCancelled;
use App\Jobs\CalculateSpatialAnalysis;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Calculates analyses, one run at a time for each. The row says what is going on:
 *
 *   change of data   revision + 1, outdated, and queued unless it already is or runs
 *   job starts       queued -> running, with a token of its own
 *   job is done      saves a version only with that token; when the revision went up
 *                    in the meantime the result is outdated again and the next run is queued
 *
 * The columns are written with queries, not models: `version` counts edits by people only.
 */
class SpatialRuns
{
    /** Longer than any run can take: its worker was stopped. */
    private const LOST_AFTER_MINUTES = 3;

    public function __construct(private readonly Calculation $calculation, private readonly LiveChannels $live, private readonly ActivityLogger $activity) {}

    /** Something the result is made from is different now. The last good result stays until the next one is ready. */
    public function outdate(SpatialAnalysis $analysis, string $reason, ?int $userId = null): void
    {
        $reasons = array_filter(explode('; ', (string) SpatialAnalysis::query()->whereKey($analysis->id)->value('reasons')));
        SpatialAnalysis::query()->whereKey($analysis->id)->update([
            'revision' => DB::raw('revision + 1'), 'is_outdated' => true, 'reasons' => mb_substr(implode('; ', array_unique([...$reasons, $reason])), 0, 500),
        ]);
        $this->queue($analysis, $userId) || $this->live->tell($analysis->id);
    }

    /** @return bool Whether it was not waiting or running already */
    public function queue(SpatialAnalysis $analysis, ?int $userId = null): bool
    {
        if (! $this->mayRun($analysis)) {
            return false;
        }
        $queued = SpatialAnalysis::query()->whereKey($analysis->id)->whereNotIn('status', ['queued', 'running'])->update(['status' => 'queued', 'progress' => 0, 'message' => null, 'started_at' => null]) > 0;
        $queued && $this->send($analysis, $userId);

        return $queued;
    }

    /** A new analysis is saved as queued. */
    public function send(SpatialAnalysis $analysis, ?int $userId = null): void
    {
        DB::afterCommit(fn () => $this->live->tell($analysis->id));
        // The delay collects changes that come shortly after each other.
        CalculateSpatialAnalysis::dispatch($analysis->id, $userId)->onQueue($analysis->kind->queue())->delay($userId === null ? now()->addSeconds(config('spatial.debounce_seconds')) : null)->afterCommit();
    }

    /** Snapshots never change; nothing is calculated for archived analyses or in projects that are on hold or closed. */
    private function mayRun(SpatialAnalysis $analysis): bool
    {
        return ! $analysis->isSnapshot() && $analysis->archived_at === null && ! in_array(Project::query()->withTrashed()->whereKey($analysis->project_id)->value('status')?->value, ['on_hold', 'completed', 'archived', null], true);
    }

    public function execute(int $id, ?int $userId = null): void
    {
        $token = (string) Str::uuid();
        $claimed = SpatialAnalysis::query()->whereKey($id)->where('status', 'queued')->update(['status' => 'running', 'run_token' => $token, 'progress' => 0, 'message' => null, 'started_at' => now()]);
        if ($claimed === 0) {
            return; // cancelled, or another worker was faster
        }
        // Read after the claim and before the data: a change from now on gives a higher revision.
        $analysis = SpatialAnalysis::query()->findOrFail($id);
        $own = fn () => SpatialAnalysis::query()->whereKey($id)->where('run_token', $token)->where('status', 'running');
        if (! $this->mayRun($analysis)) {
            $own()->update(['status' => $analysis->current_version_id === null ? 'cancelled' : 'ready', 'run_token' => null]);
            $this->live->tell($id);

            return;
        }
        $this->live->tell($id);
        $began = $last = microtime(true);
        $done = 0;
        $progress = function (int $percent) use ($own, &$last, &$done) {
            $done = max($done, min(99, $percent));
            if (microtime(true) - $last >= 0.4) {
                $last = microtime(true);
                $own()->exists() || throw new SpatialCancelled;
                $own()->update(['progress' => $done]);
            }
        };

        try {
            $made = $this->calculation->run($analysis->project_id, $analysis->kind, $analysis->filters, $analysis->settings, $analysis->seed, $progress);
            $again = $this->save($analysis, $token, $made, (int) round(1000 * (microtime(true) - $began)), $userId);
        } catch (SpatialCancelled) {
            return;
        } catch (Throwable $e) {
            $this->fail($analysis, $token, $e);

            return;
        }
        $again ? $this->send($analysis) : $this->live->tell($id);
    }

    /** @return bool Whether the data changed again while this was calculated */
    private function save(SpatialAnalysis $started, string $token, array $made, int $milliseconds, ?int $userId): bool
    {
        return DB::transaction(function () use ($started, $token, $made, $milliseconds, $userId) {
            $now = SpatialAnalysis::query()->lockForUpdate()->findOrFail($started->id);
            $now->status === 'running' && $now->run_token === $token || throw new SpatialCancelled;
            $again = $now->revision !== $started->revision;
            $reason = $started->reasons ?? 'Calculated again';
            $version = SpatialAnalysisVersion::query()->create([
                'spatial_analysis_id' => $started->id, 'number' => 1 + (int) $now->versions()->max('number'), 'reason' => $reason, 'filters' => $started->filters, 'settings' => $started->settings, 'seed' => $started->seed,
                'created_by' => $userId, 'duration_ms' => $milliseconds, ...array_intersect_key($made, array_flip(['data', 'inputs', 'result', 'software', 'sites_count', 'results_count'])),
            ]);
            SpatialAnalysis::query()->whereKey($started->id)->update([
                'status' => $again ? 'queued' : 'ready', 'is_outdated' => $again, 'current_version_id' => $version->id, 'calculated_at' => now(), 'progress' => $again ? 0 : 100, 'run_token' => null, 'message' => null,
                // Those that came while it ran belong to the next version.
                'reasons' => $again ? (implode('; ', array_diff(explode('; ', (string) $now->reasons), $started->reasons === $now->reasons ? [] : explode('; ', (string) $started->reasons))) ?: null) : null,
            ]);
            $this->prune($now, $version);
            $userId === null && $this->activity->system('spatial', 'spatial_updated', "Updated the analysis {$started->name}: {$reason}", $started, null, ['version' => $version->number, 'sites' => $version->sites_count]);

            return $again;
        });
    }

    private function prune(SpatialAnalysis $analysis, SpatialAnalysisVersion $newest): void
    {
        $analysis->versions()->where('is_kept', false)->where('number', '<=', $newest->number - config('spatial.versions_kept'))->get(['id', 'organization_id', 'spatial_analysis_id', 'is_kept'])->each->delete();
    }

    private function fail(SpatialAnalysis $analysis, ?string $token, ?Throwable $e): void
    {
        $e === null || $e instanceof ApiException || report($e);
        $message = mb_substr($e instanceof ApiException ? $e->getMessage() : 'Something went wrong during the calculation. Try again, or tell your administrator.', 0, 1000);
        $failed = SpatialAnalysis::query()->whereKey($analysis->id)->where('status', 'running')->when($token !== null, fn ($q) => $q->where('run_token', $token))->update(['status' => 'failed', 'run_token' => null, 'message' => $message]);
        if ($failed === 0) {
            return;
        }
        $this->activity->system('spatial', 'spatial_failed', "The analysis {$analysis->name} could not be calculated: {$message}", $analysis);
        // The change that came in the meantime may be the answer.
        SpatialAnalysis::query()->whereKey($analysis->id)->value('revision') > $analysis->revision && $this->queue($analysis) || $this->live->tell($analysis->id);
    }

    /** The job itself was stopped, e.g. with its worker. */
    public function lost(int $id, ?Throwable $e): void
    {
        $analysis = SpatialAnalysis::query()->find($id);
        $analysis === null || $this->fail($analysis, null, $e);
    }

    public function cancel(User $actor, SpatialAnalysis $analysis): void
    {
        $stopped = SpatialAnalysis::query()->whereKey($analysis->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'cancelled', 'run_token' => null, 'progress' => 0]);
        $stopped > 0 || throw ApiException::conflict('This analysis is not being calculated.');
        $this->activity->log('spatial', 'spatial_cancelled', "Stopped the calculation of {$analysis->name}", $analysis, actor: $actor);
        $this->live->tell($analysis->id);
    }

    /** Every minute: starts again what a stopped worker or an emptied queue left behind. */
    public function recover(): int
    {
        $lost = SpatialAnalysis::query()->where(fn (Builder $q) => $q->where('status', 'running')->where('started_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES)))
            ->orWhere(fn (Builder $q) => $q->where('status', 'queued')->where('updated_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES * 5)))->get();
        foreach ($lost as $analysis) {
            $ours = SpatialAnalysis::query()->whereKey($analysis->id)->where('status', $analysis->status)->where('run_token', $analysis->run_token)->update(['status' => 'failed', 'run_token' => null, 'message' => 'The calculation stopped without an answer.']);
            $ours > 0 && $this->queue($analysis);
        }

        return $lost->count();
    }
}
