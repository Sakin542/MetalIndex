<?php

namespace App\Services\Spatial;

use App\Enums\SampleType;
use App\Enums\SpatialKind;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Projects\ProjectTransaction;
use App\Support\Projects\ProjectAccess;
use App\Support\Spatial\AnalysisFilters;
use App\Support\Spatial\AnalysisSettings;

/** What people do with analyses. The calculation itself: SpatialRuns. */
class SpatialAnalyses
{
    public function __construct(private readonly SpatialRuns $runs, private readonly Calculation $calculation, private readonly LiveChannels $live, private readonly ActivityLogger $activity) {}

    /** @param  array{name: string, kind: string, filters: array<string, mixed>, settings: array<string, mixed>, seed?: int|null}  $values */
    public function create(User $actor, Project $project, array $values): SpatialAnalysis
    {
        $kind = SpatialKind::from($values['kind']);
        $made = $this->prepared($actor, $project->id, $kind, $values['filters'], $values['settings']);
        $this->requireRoom();

        return ProjectTransaction::run($actor, $project, 'create', function (Project $project, SpatialAnalysis $analysis) use ($actor, $values, $kind, $made) {
            $analysis->fill([...$made, 'name' => $values['name'], 'kind' => $kind, 'seed' => $values['seed'] ?? random_int(1, 2_147_483_647), 'created_by' => $actor->id]);
            $analysis->reasons = 'Created';
            $analysis->save();
            $this->log($actor, $analysis, 'created', 'Created', $this->summary($analysis));
            $this->logExcluded($actor, $analysis, []);
            $this->runs->send($analysis, $actor->id);

            return $analysis;
        }, new SpatialAnalysis(['project_id' => $project->id]));
    }

    /** @param  array<string, mixed>  $values  name, filters, settings, seed: those that are given */
    public function update(User $actor, SpatialAnalysis $analysis, array $values, int $version): void
    {
        $this->requireLive($analysis);
        $made = isset($values['filters']) || isset($values['settings'])
            ? $this->prepared($actor, $analysis->project_id, $analysis->kind, $values['filters'] ?? $analysis->filters, $values['settings'] ?? $analysis->settings) : [];

        $this->change($actor, $analysis, 'update', function (SpatialAnalysis $analysis) use ($actor, $values, $made, $version) {
            $analysis->requireVersion($version);
            $before = [$analysis->filters, $analysis->settings, $analysis->seed];
            $old = $this->summary($analysis);
            $analysis->fill([...$made, ...array_intersect_key($values, array_flip(['name', 'seed']))]);
            // Viewers never see results that nobody approved.
            $analysis->is_preliminary && $analysis->is_shared = false;
            $analysis->save();
            $this->log($actor, $analysis, 'updated', 'Changed', $this->summary($analysis), $old);
            $this->logExcluded($actor, $analysis, $before[0]['excluded']);
            // MySQL keeps the keys of JSON in its own order, which is no change: == and not ===.
            $before == [$analysis->filters, $analysis->settings, $analysis->seed] || $this->runs->outdate($analysis, 'Settings changed', $actor->id);
        });
    }

    public function run(User $actor, SpatialAnalysis $analysis): void
    {
        $this->requireLive($analysis);
        $this->requireRoom();
        $this->change($actor, $analysis, 'update', function (SpatialAnalysis $analysis) use ($actor) {
            $this->runs->queue($analysis, $actor->id) && $this->log($actor, $analysis, 'run', 'Started');
        });
    }

    /** The shown result as an analysis of its own that never changes. */
    public function snapshot(User $actor, SpatialAnalysis $analysis, string $name): SpatialAnalysis
    {
        $this->requireLive($analysis);

        return $this->change($actor, $analysis, 'snapshot', function (SpatialAnalysis $analysis) use ($actor, $name) {
            $from = $analysis->currentVersion ?? throw ApiException::conflict('There is no result yet.');
            $copy = $analysis->replicate(['mode', 'is_shared', 'status', 'is_outdated', 'revision', 'run_token', 'progress', 'message', 'reasons', 'current_version_id', 'started_at', 'archived_at', 'version'])
                // Of the result, not of what was changed since.
                ->fill(['name' => $name, 'filters' => $from->filters, 'settings' => $from->settings, 'seed' => $from->seed, 'source_id' => $analysis->id, 'created_by' => $actor->id, 'is_preliminary' => $from->isPreliminary(),
                    'environment' => $from->filters['environment'], 'heavy_metal_id' => $from->filters['metal_id'], 'pollution_index_id' => $from->filters['index_id']]);
            $copy->forceFill(['mode' => 'snapshot', 'status' => 'ready', 'is_outdated' => false, 'progress' => 100])->save();
            $version = $from->replicate(['number', 'reason', 'is_kept', 'created_at'])->fill(['spatial_analysis_id' => $copy->id, 'number' => 1, 'reason' => "Snapshot of {$analysis->name}, version {$from->number}: {$from->reason}", 'is_kept' => true, 'created_by' => $actor->id]);
            $version->save();
            SpatialAnalysis::query()->whereKey($copy->id)->toBase()->update(['current_version_id' => $version->id]);
            $this->log($actor, $copy, 'snapshot', 'Took the snapshot:', ['from' => $analysis->name, 'version' => $from->number]);

            return $copy;
        });
    }

    public function share(User $actor, SpatialAnalysis $analysis, bool $shared): void
    {
        $this->change($actor, $analysis, 'delete', function (SpatialAnalysis $analysis) use ($actor, $shared) {
            $shared && $analysis->is_preliminary && throw ApiException::unprocessable('This analysis uses results that are not approved yet, so it cannot be shared with viewers.');
            if ($analysis->is_shared !== $shared) {
                SpatialAnalysis::query()->whereKey($analysis->id)->update(['is_shared' => $shared]);
                $this->log($actor, $analysis, $shared ? 'shared' : 'unshared', $shared ? 'Shared with viewers:' : 'Stopped sharing with viewers:');
            }
        });
        $this->live->tell($analysis->id);
    }

    public function archive(User $actor, SpatialAnalysis $analysis): void
    {
        $this->change($actor, $analysis, 'delete', function (SpatialAnalysis $analysis) use ($actor) {
            if ($analysis->archived_at === null) {
                SpatialAnalysis::query()->whereKey($analysis->id)->update(['archived_at' => now(), ...($analysis->isOpen() ? ['status' => 'cancelled', 'run_token' => null, 'progress' => 0] : [])]);
                $this->log($actor, $analysis, 'archived', 'Archived');
            }
        });
        $this->live->tell($analysis->id);
    }

    /** Changes were not followed while it was archived, so a live analysis is calculated again. */
    public function restore(User $actor, SpatialAnalysis $analysis): void
    {
        $this->change($actor, $analysis, 'delete', function (SpatialAnalysis $analysis) use ($actor) {
            if ($analysis->archived_at !== null) {
                SpatialAnalysis::query()->whereKey($analysis->id)->update(['archived_at' => null]);
                $this->log($actor, $analysis, 'restored', 'Restored');
                $analysis->isSnapshot() || $this->runs->outdate($analysis->refresh(), 'Restored', $actor->id);
            }
        });
    }

    /** @param  bool  $keep  A support visit only reads: nothing is marked or logged */
    public function exported(User $actor, SpatialAnalysis $analysis, SpatialAnalysisVersion $version, string $format, bool $keep): void
    {
        if ($keep) {
            // It may stand in a paper now.
            $version->is_kept || $version->update(['is_kept' => true]);
            $this->log($actor, $analysis, 'exported', 'Exported', ['format' => $format, 'version' => $version->number]);
        }
    }

    /** Complete settings, after everything that can be known before the calculation was checked. @return array<string, mixed> */
    private function prepared(User $actor, int $projectId, SpatialKind $kind, array $filters, array $settings): array
    {
        $filters = AnalysisFilters::clean($filters);
        $filters['status'] === 'approved' || ProjectAccess::for($actor)->seesInternal($projectId) || throw ApiException::forbidden('Only people who work in this project can use results that are not approved yet.');
        $settings = AnalysisSettings::clean($kind, $settings, $environment = SampleType::from($filters['environment']));
        $this->calculation->verify($projectId, $kind, $filters, $settings);

        return ['filters' => $filters, 'settings' => $settings, 'environment' => $environment, 'heavy_metal_id' => $filters['metal_id'], 'pollution_index_id' => $filters['index_id'], 'is_preliminary' => $filters['status'] === 'preliminary', 'depends_on' => AnalysisSettings::dependsOn($kind, $settings)];
    }

    private function requireRoom(): void
    {
        SpatialAnalysis::query()->whereIn('status', ['queued', 'running'])->count() < config('spatial.limits.open_jobs') || throw ApiException::tooManyRequests('Many analyses of your organization are being calculated. Try again in a moment.', 15);
    }

    private function requireLive(SpatialAnalysis $analysis): void
    {
        $analysis->isSnapshot() && throw ApiException::conflict('A snapshot never changes. Use the live analysis it was taken from, or create a new one.');
        $analysis->archived_at === null || throw ApiException::conflict('This analysis is archived. Restore it first.');
    }

    private function change(User $actor, SpatialAnalysis $analysis, string $ability, callable $change): mixed
    {
        return ProjectTransaction::run($actor, $analysis->project, $ability, fn (Project $project, SpatialAnalysis $analysis) => $change($analysis), $analysis);
    }

    /** @return array<string, mixed> */
    private function summary(SpatialAnalysis $analysis): array
    {
        return ['name' => $analysis->name, 'kind' => $analysis->kind->value, 'filters' => array_diff_key($analysis->filters, ['excluded' => 0]), 'settings' => array_diff_key($analysis->settings, ['shape' => 0]), 'seed' => $analysis->seed];
    }

    /** @param  list<array{site_id: int, reason: string}>  $before */
    private function logExcluded(User $actor, SpatialAnalysis $analysis, array $before): void
    {
        $new = array_values(array_filter($analysis->filters['excluded'], fn (array $row) => ! in_array($row['site_id'], array_column($before, 'site_id'), true)));
        $new === [] || $this->log($actor, $analysis, 'points_excluded', 'Excluded '.count($new).(count($new) === 1 ? ' site from' : ' sites from'), ['excluded' => $new]);
    }

    private function log(User $actor, SpatialAnalysis $analysis, string $action, string $what, ?array $new = null, ?array $old = null): void
    {
        $this->activity->log('spatial', "spatial_{$action}", str_ends_with($what, ':') ? "{$what} {$analysis->name}" : "{$what} the analysis {$analysis->name}", $analysis, $old, $new, actor: $actor);
    }
}
