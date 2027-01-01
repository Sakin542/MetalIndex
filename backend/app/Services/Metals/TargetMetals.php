<?php

namespace App\Services\Metals;

use App\Enums\EnvironmentalMedium;
use App\Enums\SampleType;
use App\Http\Responses\ApiResponse;
use App\Models\AnalysisUse;
use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\SampleTransfer;
use App\Models\StandardLimit;
use App\Services\Samples\HoldingTimes;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;

/** The metals a project looks for, what is there for each of them already, and what nobody has set yet. */
class TargetMetals
{
    public function __construct(private readonly HoldingTimes $holding) {}

    /** @return array<string, mixed> */
    public function of(Project $project): array
    {
        $ids = $project->target_metals ?? [];
        $metals = HeavyMetal::query()->whereKey($ids)->inOrder()->get();
        $types = array_values(array_filter(array_map(fn (string $e) => SampleType::tryFrom($e), $project->environments ?? [])));
        $uses = $this->uses($project, $ids);
        $limits = StandardLimit::query()->whereIn('heavy_metal_id', $ids)->get(['id', 'organization_id', 'heavy_metal_id', 'sample_type', 'environmental_medium']);

        return [
            'project' => $project->only(['id', 'name', 'version']), 'sample_types' => array_map(fn (SampleType $t) => ['value' => $t->value, 'label' => $t->label()], $types),
            'metals' => $metals->map(fn (HeavyMetal $m) => [
                ...$m->only(['id', 'symbol', 'name', 'name_bn', 'atomic_number']), 'type' => $m->type->value, 'state' => $m->state->value, 'is_standard' => $m->isStandard(), 'is_form' => $m->isForm(), 'verified' => $m->isStandard() || $m->verified_at !== null,
                'uses' => $uses[$m->id], 'warnings' => $this->warnings($m, $types, $limits),
            ])->all(),
        ];
    }

    /**
     * Taking a metal off the list deletes nothing. The first answer shows what is there for it.
     *
     * @param  list<int>  $next
     */
    public function confirmRemoval(Project $project, array $next, bool $confirmed): void
    {
        $gone = array_values(array_diff($project->target_metals ?? [], $next));
        if ($confirmed || $gone === []) {
            return;
        }
        $used = array_filter($this->uses($project, $gone), fn (array $n) => array_sum($n) > 0);
        if ($used === []) {
            return;
        }
        $names = HeavyMetal::query()->whereKey(array_keys($used))->inOrder()->get(HeavyMetal::BRIEF);
        throw new HttpResponseException(ApiResponse::error('There is work for these metals in the project already. It stays when you take them off the list.', 409, code: 'target_metals_in_use', data: [
            'metals' => $names->map(fn (HeavyMetal $m) => [...$m->only(['id', 'symbol', 'name']), 'uses' => $used[$m->id]])->all(),
        ]));
    }

    /** @param  list<int>  $ids  @return array<int, array{samples: int, results: int, analyses: int, transfers: int}> */
    private function uses(Project $project, array $ids): array
    {
        $results = Measurement::query()->whereIn('heavy_metal_id', $ids)->whereHas('sample', fn ($q) => $q->where('project_id', $project->id))
            ->toBase()->groupBy('heavy_metal_id')->selectRaw('heavy_metal_id, count(*) as results, count(distinct sample_id) as samples')->get()->keyBy('heavy_metal_id');
        $named = fn (string $model) => $model::query()->where('project_id', $project->id)->whereNotNull('metal_ids')->pluck('metal_ids')->flatten()->countBy();
        [$analyses, $transfers] = [$named(AnalysisUse::class), $named(SampleTransfer::class)];
        $uses = [];
        foreach ($ids as $id) {
            $uses[$id] = ['samples' => (int) ($results[$id]->samples ?? 0), 'results' => (int) ($results[$id]->results ?? 0), 'analyses' => $analyses[$id] ?? 0, 'transfers' => $transfers[$id] ?? 0];
        }

        return $uses;
    }

    /**
     * For a form only its own rules and limits count, never those of the total.
     *
     * @param  list<SampleType>  $types  @param  Collection<int, StandardLimit>  $limits
     * @return list<array{kind: string, sample_types: list<string>, text: string}>
     */
    private function warnings(HeavyMetal $metal, array $types, Collection $limits): array
    {
        $own = $limits->where('heavy_metal_id', $metal->id);
        $has = fn (SampleType $type) => $own->contains(fn (StandardLimit $l) => $l->sample_type === $type || ($l->sample_type === null
            && ($l->environmental_medium === $type->medium() || ($l->environmental_medium === EnvironmentalMedium::Solid && ! $type->isWater()))));
        $without = ['holding' => array_filter($types, fn (SampleType $t) => ! $this->holding->isSet($t, $metal)), 'limit' => array_filter($types, fn (SampleType $t) => ! $has($t))];
        $warnings = [];
        foreach (array_filter($without) as $kind => $missing) {
            $names = strtolower(implode(', ', array_map(fn (SampleType $t) => $t->label(), $missing)));
            $warnings[] = ['kind' => $kind, 'sample_types' => array_column($missing, 'value'), 'text' => $kind === 'holding' ? "Holding time not set for {$names}." : "No limit stored for {$names}."];
        }

        return $warnings;
    }
}
