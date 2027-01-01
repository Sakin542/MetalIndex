<?php

namespace App\Services\Research;

use App\Enums\QcKind;
use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\Standard;
use App\Models\User;
use App\Services\Units\UnitConverter;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The results every calculation starts from: approved, visible to the person, in one unit
 * (water mg/L, soil and sediment mg/kg). A result below the detection limit counts as half
 * of that limit and is marked.
 */
class Concentrations
{
    public const UNIT = ['water' => 'mg/L', 'solid' => 'mg/kg'];

    public const SAMPLE_TYPES = ['water' => ['drinking_water', 'surface_water', 'groundwater', 'wastewater'], 'solid' => ['soil', 'sediment']];

    /** The reference for maps and alerts, by issuing authority. */
    private const DEFAULT_REFERENCE = ['water' => 'WHO', 'solid' => 'Turekian & Wedepohl (1961)'];

    /**
     * @return Collection<int, array{id: int, metal: string, total: string|null, metal_version: int, value: float, below_limit: bool, sample_id: int, sample: string, type: string, date: string, site_id: int, site: string, latitude: float, longitude: float, project: string}>
     */
    public function approved(User $user, string $medium, ?int $projectId = null, ?string $metal = null): Collection
    {
        return Measurement::query()->approved()->visibleTo($user)
            ->whereHas('sample', fn (Builder $q) => $q->whereIn('sample_type', self::SAMPLE_TYPES[$medium])->where('qc_kind', QcKind::Normal)
                ->when($projectId !== null, fn (Builder $q) => $q->where('project_id', $projectId)))
            ->when($metal !== null, fn (Builder $q) => $q->whereHas('heavyMetal', fn (Builder $q) => $q->coded($metal)))
            ->with(['heavyMetal:'.implode(',', HeavyMetal::BRIEF), 'heavyMetal.parent:'.implode(',', HeavyMetal::BRIEF), 'sample:id,sample_code,sample_type,collection_date,sampling_site_id,project_id', 'sample.samplingSite' => fn ($q) => $q->withTrashed()->select('id', 'site_name', 'latitude', 'longitude'), 'sample.project:id,name'])
            ->orderBy('heavy_metal_id')->orderBy('id')->get()
            ->map(function (Measurement $result) use ($medium) {
                $value = self::value($result, $medium);

                return $value === null ? null : [
                    'id' => $result->id, 'metal' => $result->heavyMetal->code(), 'total' => $result->heavyMetal->parent?->code(), 'metal_version' => $result->metal_version, 'value' => $value, 'below_limit' => $result->measured_value === null,
                    'sample_id' => $result->sample_id, 'sample' => $result->sample->sample_code, 'type' => $result->sample->sample_type->value, 'date' => $result->sample->collection_date->toDateString(),
                    'site_id' => $result->sample->sampling_site_id, 'site' => $result->sample->samplingSite->site_name,
                    'latitude' => (float) $result->sample->samplingSite->latitude, 'longitude' => (float) $result->sample->samplingSite->longitude,
                    'project' => $result->sample->project?->name ?? '',
                ];
            })->filter()->values();
    }

    /** NULL when it cannot be expressed in the unit of the medium. */
    public static function value(Measurement $result, string $medium): ?float
    {
        return match (true) {
            $result->measured_value !== null => self::convert($result->measured_value, $result->unit, $medium),
            $result->value_qualifier === '<LOD' && $result->detection_limit !== null && ($limit = self::convert($result->detection_limit, $result->unit, $medium)) !== null => $limit / 2,
            default => null,
        };
    }

    /** The stored decimal in the unit of the medium (UnitConverter); a float only from here on, for statistics. */
    public static function convert(string $value, string $unit, string $medium): ?float
    {
        $converted = UnitConverter::tryConvert($value, $unit, self::UNIT[$medium]);

        return $converted === null ? null : (float) $converted;
    }

    /** @return array<string, float> HeavyMetal::code() => limit in the unit of the medium */
    public function limits(Standard $standard, string $medium): array
    {
        $limits = [];

        foreach ($standard->limits()->with('heavyMetal:'.implode(',', HeavyMetal::BRIEF))->orderBy('id')->get() as $limit) {
            $value = $limit->limit_value === null ? null : self::convert($limit->limit_value, $limit->unit, $medium);
            if ($value !== null && $value > 0) {
                $limits[$limit->heavyMetal->code()] ??= $value;
            }
        }

        return $limits;
    }

    public function defaultReference(string $medium): ?Standard
    {
        return Standard::query()->whereNull('organization_id')->where('issuing_authority', self::DEFAULT_REFERENCE[$medium])->orderBy('id')->first();
    }

    /**
     * Mean of every site for one metal, compared with the reference.
     *
     * @return array{sites: list<array<string, mixed>>, reference: array{name: string, value: float|null}|null, unit: string}
     */
    public function bySite(User $user, string $medium, string $metal, ?int $projectId = null, ?Standard $standard = null): array
    {
        $standard ??= $this->defaultReference($medium);
        $limit = $standard === null ? null : ($this->limits($standard, $medium)[$metal] ?? null);

        $sites = $this->approved($user, $medium, $projectId, $metal)->groupBy('site_id')->map(function (Collection $rows) use ($limit) {
            $mean = $rows->avg('value');

            return [
                ...collect($rows->first())->only(['site_id', 'site', 'latitude', 'longitude', 'project'])->all(),
                'n' => $rows->count(), 'mean' => $mean, 'max' => $rows->max('value'), 'last_date' => $rows->max('date'), 'ratio' => $limit === null ? null : $mean / $limit,
            ];
        })->sortByDesc('mean')->values()->all();

        return ['sites' => $sites, 'reference' => $standard === null ? null : ['name' => $standard->name, 'value' => $limit], 'unit' => self::UNIT[$medium]];
    }

    public static function mediumOf(Measurement $result): ?string
    {
        $type = $result->sample->sample_type->value;

        return collect(self::SAMPLE_TYPES)->search(fn (array $types) => in_array($type, $types, true)) ?: null;
    }

    public static function mayView(ProjectAccess $access, string $permission): bool
    {
        return $access->organization->support !== null || $access->may($permission);
    }
}
