<?php

namespace App\Services\Spatial;

use App\Models\IndexResult;
use App\Models\MapLayer;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SpatialAnalysis;
use App\Models\StandardLimit;
use App\Support\Spatial\AnalysisFilters;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Notices saved changes and marks the analyses they concern as outdated: the same project,
 * metal or index, environment, period and depth.
 *
 * Changes are collected until the transaction is committed and looked at once, so an
 * import of 500 results outdates an analysis one time. After a rollback nothing happens.
 */
class LiveUpdates
{
    /** Changes of the open transaction. An object, so that every callback of it finds the same list. */
    private ?\ArrayObject $open = null;

    public function __construct(private readonly SpatialRuns $runs) {}

    /** Results: whichever column decides whether and how a result is used.*/
    public function measurement(Measurement $result, bool $approved): void
    {
        $this->note(['type' => 'result', 'sample_id' => $result->sample_id, 'metal_id' => $result->heavy_metal_id, 'approved' => $approved]);
        if ($result->exists && $result->isDirty(['sample_id', 'heavy_metal_id'])) { // where it was before
            $this->note(['type' => 'result', 'sample_id' => (int) $result->getRawOriginal('sample_id'), 'metal_id' => (int) $result->getRawOriginal('heavy_metal_id'), 'approved' => $approved]);
        }
    }

    public function index(int $sampleId, int $indexId): void
    {
        $this->note(['type' => 'index', 'sample_id' => $sampleId, 'index_id' => $indexId]);
    }

    /** What its results were used as before; what they are now is read afterwards. */
    public function sample(Sample $sample): void
    {
        $old = $sample->getRawOriginal();
        $this->note(['type' => 'sample', 'sample_id' => $sample->id, 'before' => isset($old['id']) ? self::facts((object) $old) : null]);
    }

    public function site(SamplingSite $site, string $reason): void
    {
        $this->note(['type' => 'site', 'site_id' => $site->id, 'project_id' => $site->project_id, 'reason' => $reason]);
    }

    /** A layer, limit or study area. */
    public function dependency(Model $record): void
    {
        [$key, $reason] = match (true) {
            $record instanceof ProjectStudyArea => ['area', 'Study area changed'],
            $record instanceof MapLayer && $record->isSystem() => ["system:{$record->code}", "Map layer {$record->name} changed"],
            $record instanceof MapLayer => ["layer:{$record->id}", "Map layer {$record->name} changed"],
            $record instanceof StandardLimit => ["limit:{$record->id}", 'Limit of a standard changed'],
        };
        $this->note(['type' => 'dependency', 'key' => $key, 'project_id' => $record->project_id ?? null, 'reason' => $reason]);
    }

    /** Active again: what changed in the meantime is calculated now. */
    public function reopened(Project $project): void
    {
        $this->note(['type' => 'reopened', 'project_id' => $project->id]);
    }

    /** @param  array<string, mixed>  $change */
    private function note(array $change): void
    {
        $changes = $this->open ??= new \ArrayObject;
        $changes->append($change);
        $organization = TenantContext::current()->id();
        // Every change has a callback: that of a savepoint which was rolled back is dropped by Laravel. The first one does the work.
        DB::afterCommit(function () use ($changes, $organization) {
            $this->open === $changes && $this->open = null;
            $all = $changes->exchangeArray([]);
            if ($all !== []) {
                // A failure here must not turn a saved change into an error for the person who made it.
                rescue(fn () => $this->look($all, $organization));
            }
        });
    }

    /** @param  list<array<string, mixed>>  $changes */
    private function look(array $changes, ?int $organization): void
    {
        $changes = collect($changes)->unique(fn (array $c) => serialize($c))->groupBy('type');
        if ($organization === null) {
            // Something shared by all organizations: the analyses are found once, and outdated one organization after the other.
            foreach ($changes->get('dependency', []) as $change) {
                foreach (AcrossOrganizations::spatialAnalysesUsing($change['key']) as $id => $analyses) {
                    TenantContext::current()->run($id, fn () => SpatialAnalysis::query()->findMany($analyses)->each(fn (SpatialAnalysis $a) => $this->runs->outdate($a, $change['reason'])));
                }
            }

            return;
        }

        TenantContext::current()->run($organization, function () use ($changes) {
            $facts = [...$this->ofResults($changes->get('result', collect())->all()), ...$this->ofResults($changes->get('index', collect())->all()), ...$this->ofSamples($changes->get('sample', collect())->all()), ...$this->ofSites($changes->get('site', collect())->all())];
            $outdated = [];
            foreach (collect($facts)->groupBy('project_id') as $project => $rows) {
                foreach ($this->live()->where('project_id', $project)->get() as $analysis) {
                    $reasons = $rows->filter(fn (array $fact) => $this->concerns($analysis, $fact))->pluck('reason')->unique();
                    $reasons->isEmpty() || $outdated[$analysis->id] = [$analysis, $reasons->implode('; ')];
                }
            }
            foreach ($changes->get('dependency', []) as $change) {
                foreach ($this->live()->whereJsonContains('depends_on', $change['key'])->when($change['project_id'], fn (Builder $q, int $id) => $q->where('project_id', $id))->get() as $analysis) {
                    $outdated[$analysis->id] = [$analysis, trim(($outdated[$analysis->id][1] ?? '').'; '.$change['reason'], '; ')];
                }
            }
            foreach ($outdated as [$analysis, $reason]) {
                $this->runs->outdate($analysis, $reason);
            }
            foreach ($changes->get('reopened', []) as $change) {
                $this->live()->where('project_id', $change['project_id'])->where('is_outdated', true)->get()->each(fn (SpatialAnalysis $a) => $this->runs->queue($a));
            }
        });
    }

    /** @return Builder<SpatialAnalysis> */
    private function live(): Builder
    {
        return SpatialAnalysis::query()->where('mode', 'live')->whereNull('archived_at');
    }

    /** @param  array<string, mixed>  $fact */
    private function concerns(SpatialAnalysis $analysis, array $fact): bool
    {
        return $analysis->environment->value === $fact['environment']
            && ($fact['approved'] || $analysis->is_preliminary)
            && ($fact['metal_id'] === null ? $analysis->pollution_index_id === $fact['index_id'] : $analysis->heavy_metal_id === $fact['metal_id'])
            && AnalysisFilters::takes($analysis->filters, $fact['date'], $fact['depth']);
    }

    private const SAMPLE = ['id', 'organization_id', 'project_id', 'sampling_site_id', 'sample_type', 'collection_date', 'sample_depth', 'depth_unit'];

    /** @return array<string, mixed> Of a sample as it is in the database */
    private static function facts(object $sample): array
    {
        return ['project_id' => (int) $sample->project_id, 'environment' => $sample->sample_type, 'date' => substr((string) $sample->collection_date, 0, 10), 'depth' => AnalysisFilters::metres($sample->sample_depth ?? null, $sample->depth_unit ?? null)];
    }

    /** @param  list<array<string, mixed>>  $changes  Of results or index values */
    private function ofResults(array $changes): array
    {
        $samples = $this->samples(array_column($changes, 'sample_id'));

        return collect($changes)->filter(fn (array $c) => isset($samples[$c['sample_id']]))->map(fn (array $c) => [
            ...$samples[$c['sample_id']], 'metal_id' => $c['metal_id'] ?? null, 'index_id' => $c['index_id'] ?? null, 'approved' => $c['approved'] ?? true, 'reason' => isset($c['index_id']) ? 'Index values changed' : 'Results changed',
        ])->unique(fn (array $f) => serialize($f))->values()->all();
    }

    /** @param  list<int>  $ids  @return array<int, array<string, mixed>> */
    private function samples(array $ids): array
    {
        $found = [];
        foreach (array_chunk(array_unique($ids), 1000) as $some) {
            $found += Sample::query()->withTrashed()->whereIn('id', $some)->toBase()->get(self::SAMPLE)->keyBy('id')->map(self::facts(...))->all();
        }

        return $found;
    }

    /** What the samples were and what they are now, for each of their metals. @param  list<array<string, mixed>>  $changes */
    private function ofSamples(array $changes): array
    {
        $before = collect($changes)->whereNotNull('before')->groupBy('sample_id');

        return $this->ofPlaces(array_column($changes, 'sample_id'), 'A sample was changed', $before->map(fn ($rows) => $rows->pluck('before')->all())->all());
    }

    /** @param  list<array<string, mixed>>  $changes */
    private function ofSites(array $changes): array
    {
        $facts = [];
        foreach (collect($changes)->groupBy('reason') as $reason => $rows) {
            $ids = Sample::query()->withTrashed()->whereIn('sampling_site_id', $rows->pluck('site_id')->unique())->pluck('id')->all();
            array_push($facts, ...$this->ofPlaces($ids, $reason));
        }

        return $facts;
    }

    /** @param  list<int>  $ids  Of samples  @param  array<int, list<array<string, mixed>>>  $before */
    private function ofPlaces(array $ids, string $reason, array $before = []): array
    {
        $facts = [];
        $samples = $this->samples($ids);
        foreach (array_chunk(array_keys($samples), 1000) as $some) {
            $uses = Measurement::query()->whereIn('sample_id', $some)->distinct()->toBase()->get(['sample_id', 'heavy_metal_id', 'validation_status'])
                ->map(fn (object $m) => [$m->sample_id, ['metal_id' => $m->heavy_metal_id, 'index_id' => null, 'approved' => $m->validation_status === 'approved', 'reason' => $reason]])
                ->concat(IndexResult::query()->whereIn('sample_id', $some)->where('calculation_status', 'completed')->distinct()->toBase()->get(['sample_id', 'pollution_index_id'])
                    ->map(fn (object $i) => [$i->sample_id, ['metal_id' => null, 'index_id' => $i->pollution_index_id, 'approved' => true, 'reason' => $reason]]));
            foreach ($uses as [$sample, $use]) {
                foreach ([$samples[$sample], ...($before[$sample] ?? [])] as $sampleFacts) {
                    $fact = [...$sampleFacts, ...$use];
                    $facts[serialize($fact)] = $fact;
                }
            }
        }

        return array_values($facts);
    }
}
