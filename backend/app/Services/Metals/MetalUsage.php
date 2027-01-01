<?php

namespace App\Services\Metals;

use App\Http\Resources\StandardLimitResource;
use App\Models\AnalysisUse;
use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\MetalGroupItem;
use App\Models\PreservationRule;
use App\Models\Project;
use App\Models\SampleTransfer;
use App\Models\SpatialAnalysis;
use App\Models\StandardLimit;
use App\Services\Samples\SampleOptions;
use App\Support\Projects\ProjectAccess;
use App\Support\Research\ResearchModules;

/** Where a metal is used. Numbers for a person only count what that person may see. */
class MetalUsage
{
    public const NONE = ['projects' => 0, 'samples' => 0, 'results' => 0, 'limits' => 0, 'rules' => 0];

    /** For a whole list with five queries. @return array<int, array{projects: int, samples: int, results: int, limits: int, rules: int}> */
    public function counts(ProjectAccess $access): array
    {
        $counts = [];
        $add = function (string $what, iterable $numbers) use (&$counts) {
            foreach ($numbers as $id => $number) {
                $counts[$id] = [...($counts[$id] ?? self::NONE), $what => (int) $number];
            }
        };
        $add('projects', $this->projects($access)->pluck('target_metals')->flatten()->countBy());
        if ($access->organization->support !== null || $access->may('measurements.view')) {
            $results = ResearchModules::get('measurements')->query($access)->toBase()->groupBy('heavy_metal_id')->selectRaw('heavy_metal_id, count(*) as results, count(distinct sample_id) as samples')->get();
            $add('results', $results->pluck('results', 'heavy_metal_id'));
            $add('samples', $results->pluck('samples', 'heavy_metal_id'));
        }
        $add('limits', StandardLimit::query()->toBase()->groupBy('heavy_metal_id')->selectRaw('heavy_metal_id, count(*) as n')->pluck('n', 'heavy_metal_id'));
        $add('rules', PreservationRule::query()->where('is_active', true)->whereNotNull('heavy_metal_id')->toBase()->groupBy('heavy_metal_id')->selectRaw('heavy_metal_id, count(*) as n')->pluck('n', 'heavy_metal_id'));

        return $counts;
    }

    /** What the profile links to. @return array<string, mixed> */
    public function of(HeavyMetal $metal, ProjectAccess $access): array
    {
        $projects = $this->projects($access)->filter(fn (Project $p) => in_array($metal->id, $p->target_metals, true));
        $rules = PreservationRule::query()->where('is_active', true)->with('heavyMetal:'.implode(',', HeavyMetal::BRIEF))
            // A form has only its own rules; an element also those for all metals.
            ->where(fn ($q) => $q->where('heavy_metal_id', $metal->id)->when(! $metal->isForm(), fn ($q) => $q->orWhereNull('heavy_metal_id')))
            ->orderBy('sample_type')->orderBy('id')->get();
        $limits = StandardLimit::query()->where('heavy_metal_id', $metal->id)->with('standard')->orderBy('standard_id')->orderBy('id')->get();

        return [
            'counts' => $this->counts($access)[$metal->id] ?? self::NONE,
            'projects' => $projects->take(100)->map(fn (Project $p) => [...$p->only(['id', 'name', 'project_code']), 'status' => $p->status->value])->values()->all(),
            'limits' => StandardLimitResource::collection($limits)->resolve(), 'rules' => $rules->map(SampleOptions::rule(...))->all(),
        ];
    }

    /**
     * Everything that names this metal, whoever may see it, in words. While there is something
     * the metal cannot be deleted, and its symbol, element and parent stay as they are.
     *
     * @return list<string>
     */
    public function keeps(HeavyMetal $metal): array
    {
        $names = [
            'results' => Measurement::query()->where('heavy_metal_id', $metal->id),
            'limits' => StandardLimit::query()->where('heavy_metal_id', $metal->id),
            'preservation rules' => PreservationRule::query()->where('heavy_metal_id', $metal->id),
            'spatial analyses' => SpatialAnalysis::query()->where('heavy_metal_id', $metal->id),
            'target metals of projects' => Project::query()->withTrashed()->whereJsonContains('target_metals', $metal->id),
            'transfers' => SampleTransfer::query()->whereJsonContains('metal_ids', $metal->id),
            'samples taken for analysis' => AnalysisUse::query()->whereJsonContains('metal_ids', $metal->id),
            'forms of it' => HeavyMetal::query()->withTrashed()->where('parent_id', $metal->id),
            'saved groups' => MetalGroupItem::query()->where('heavy_metal_id', $metal->id),
        ];

        return array_keys(array_filter($names, fn ($query) => $query->exists()));
    }

    /** @return \Illuminate\Support\Collection<int, Project> */
    private function projects(ProjectAccess $access): \Illuminate\Support\Collection
    {
        return Project::query()->visibleTo($access->user)->whereNotNull('target_metals')->orderBy('name')->get(['id', 'organization_id', 'name', 'project_code', 'status', 'target_metals']);
    }
}
