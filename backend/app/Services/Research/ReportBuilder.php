<?php

namespace App\Services\Research;

use App\Models;
use App\Models\Project;
use App\Models\Report;
use App\Models\User;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Builder;

/**
 * The content of a report: the numbers of the project at one moment, kept in a private
 * file. New results do not change it; refresh() makes it again while it is a draft.
 */
class ReportBuilder
{
    public function __construct(private readonly Concentrations $concentrations) {}

    public function build(Report $report, User $author): void
    {
        $old = $report->file_path;
        $report->forceFill([
            'file_path' => TenantFiles::put(json_encode($this->collect($report->project()->firstOrFail(), $author), JSON_THROW_ON_ERROR), 'reports', 'json'),
            'file_format' => 'json', 'generated_at' => now(),
        ])->save();
        TenantFiles::delete($old);
    }

    /** @return array<string, mixed>|null */
    public function content(Report $report): ?array
    {
        $json = $report->file_format === 'json' ? TenantFiles::read($report->file_path) : null;

        return $json === null ? null : json_decode($json, true);
    }

    /** Rows for the CSV. @return list<list<mixed>> */
    public function rows(Report $report): array
    {
        $rows = [];
        foreach ($this->content($report)['metals'] ?? [] as $m) {
            $rows[] = [$m['medium'], $m['metal'], $m['unit'], $m['n'], $m['mean'], $m['median'], $m['sd'], $m['min'], $m['max'], $m['reference'], $m['above']];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function collect(Project $project, User $author): array
    {
        $metals = [];
        $sites = [];
        $results = 0;
        $references = [];
        $versions = collect();

        foreach (array_keys(Concentrations::UNIT) as $medium) {
            $rows = $this->concentrations->approved($author, $medium, $project->id);
            $standard = $this->concentrations->defaultReference($medium);
            $limits = $standard === null ? [] : $this->concentrations->limits($standard, $medium);
            $results += $rows->count();
            $versions = $versions->concat($rows->map(fn (array $r) => ['metal' => $r['metal'], 'version' => $r['metal_version']]));
            if ($rows->isNotEmpty() && $standard !== null) {
                $references[$medium] = $standard->name;
            }
            foreach ($rows->groupBy('metal') as $metal => $group) {
                $limit = $limits[$metal] ?? null;
                $metals[] = ['medium' => $medium, 'metal' => $metal, 'unit' => Concentrations::UNIT[$medium], ...Statistics::summary($group->pluck('value')->all()),
                    'reference' => $limit, 'above' => $limit === null ? null : $group->where('value', '>', $limit)->count()];
            }
            foreach ($rows->unique('site_id') as $row) {
                $sites[$row['site_id']] = ['name' => $row['site'], 'latitude' => $row['latitude'], 'longitude' => $row['longitude']];
            }
        }

        $latest = Models\Analysis::query()->where('project_id', $project->id)->where('analysis_type', 'pollution_index')->where('status', 'completed')->latest('id')->first();
        $quality = Models\QAQCRecord::query()->whereHas('sample', fn (Builder $q) => $q->where('project_id', $project->id))->get('result_status')->countBy(fn ($r) => $r->result_status->value);

        return [
            'project' => ['name' => $project->name, 'code' => $project->project_code, 'description' => $project->description, 'objectives' => $project->objectives()->whereNot('status', 'dropped')->pluck('title')->implode("\n") ?: null,
                'start_date' => $project->start_date?->toDateString(), 'end_date' => $project->end_date?->toDateString()],
            'generated_at' => now()->toIso8601String(),
            'counts' => ['sites' => $project->samplingSites()->count(), 'samples' => $project->samples()->environmental()->count(), 'results' => $results],
            'references' => $references,
            'metals' => $metals,
            // What was known about each metal at the time: metal_versions.
            'metal_versions' => $versions->unique()->sortBy(['metal', 'version'])->values()->all(),
            'sites' => array_values($sites),
            'indices' => $latest === null ? [] : $latest->indexResults()->with(['pollutionIndex:id,code', 'sample:id,sample_code'])->get()->map(fn (Models\IndexResult $r) => [
                'code' => $r->pollutionIndex->code, 'metal' => $r->calculation_metadata['metal'] ?? null, 'sample' => $r->sample?->sample_code, 'value' => (float) $r->result_value, 'classification' => $r->classification,
            ])->all(),
            'quality' => $quality->all(),
            'citations' => Models\Citation::query()->where('project_id', $project->id)->whereNull('research_note_id')->orderBy('authors')->get(['title', 'authors', 'publication_year', 'journal', 'doi'])->map->only(['title', 'authors', 'publication_year', 'journal', 'doi'])->all(),
            'method' => 'Approved results only. A result below the detection limit counts as half of that limit.',
        ];
    }
}
