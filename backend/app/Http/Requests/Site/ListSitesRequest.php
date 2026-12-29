<?php

namespace App\Http\Requests\Site;

use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Enums\SitePurpose;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Http\Requests\ApiListRequest;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Services\Map\LayerFeatures;
use App\Support\Map\Box;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The list of sites, their points on the map and the export. Archived sites are left out unless site_status=archived. */
class ListSitesRequest extends ApiListRequest
{
    private const AREA = ['division', 'district', 'subdistrict', 'union_ward', 'village', 'city', 'postal_code'];

    protected function filterRules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'site_type' => ['nullable', Rule::enum(SiteType::class)],
            'purpose' => ['nullable', Rule::enum(SitePurpose::class)],
            'site_status' => ['nullable', Rule::enum(SiteStatus::class)],
            'area' => ['nullable', 'string', 'max:100'],
            // Only sites with such samples.
            'sample_type' => ['nullable', Rule::enum(SampleType::class)],
            'sample_status' => ['nullable', Rule::enum(SampleStatus::class)],
            // Registered between these days.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            // The map: west,south,east,north; an administrative area; an outline "lng,lat;lng,lat;..." that was drawn.
            'bbox' => ['nullable', 'string', fn (string $name, mixed $value, \Closure $fail) => Box::parse($value) === null ? $fail('The part of the map is not valid.') : null],
            'admin_area' => ['nullable', 'string', 'regex:/^(division|district|upazila|union):[A-Za-z0-9]{1,60}$/D'],
            'drawn' => ['nullable', 'string', 'max:6000', 'regex:/^-?\d{1,3}(\.\d+)?,-?\d{1,2}(\.\d+)?(;-?\d{1,3}(\.\d+)?,-?\d{1,2}(\.\d+)?){2,199}$/D'],
            'sort' => ['nullable', Rule::in(['site_code', 'site_name', 'site_type', 'site_status', 'district', 'created_at', 'updated_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /** The sites this person sees, filtered and sorted. @return Builder<SamplingSite> */
    public function rows(): Builder
    {
        /** @var Project|null $project */
        $project = $this->route('project');
        $filters = array_filter([...$this->filters(), ...($project === null ? [] : ['project_id' => $project->id])], fn ($value) => $value !== null);
        $like = fn (string $text) => '%'.addcslashes($text, '%_\\').'%';
        $any = fn (array $columns, string $text) => fn (Builder $q) => $q->where(function (Builder $or) use ($columns, $text, $like) {
            foreach ($columns as $column) {
                $or->orWhereLike($column, $like($text));
            }
        });

        return SamplingSite::query()->visibleTo($this->user())
            ->when($filters['site_status'] ?? null, fn (Builder $q, $status) => $q->where('site_status', $status), fn (Builder $q) => $q->current())
            ->when($filters['project_id'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($filters['site_type'] ?? null, fn (Builder $q, $type) => $q->where('site_type', $type))
            ->when($filters['purpose'] ?? null, fn (Builder $q, $purpose) => $q->where('purpose', $purpose))
            ->when($filters['area'] ?? null, fn (Builder $q, $area) => $q->tap($any(self::AREA, $area)))
            ->when($filters['search'] ?? null, fn (Builder $q, $text) => $q->tap($any(['site_name', 'site_code', 'field_code'], $text)))
            ->when(isset($filters['sample_type']) || isset($filters['sample_status']), fn (Builder $q) => $q->whereIn('sampling_sites.id', $this->samples()->select('sampling_site_id')))
            ->when($filters['from'] ?? null, fn (Builder $q, $day) => $q->where('created_at', '>=', "{$day} 00:00:00"))
            ->when($filters['to'] ?? null, fn (Builder $q, $day) => $q->where('created_at', '<=', "{$day} 23:59:59"))
            ->when(Box::parse($filters['bbox'] ?? null), fn (Builder $q, Box $box) => $q->withinBounds($box->south, $box->west, $box->north, $box->east))
            ->when($filters['admin_area'] ?? null, fn (Builder $q, $area) => $q->whereRaw('ST_Contains((SELECT geom FROM map_features WHERE id = ?), sampling_sites.location)', [app(LayerFeatures::class)->area($area) ?? 0]))
            ->when($filters['drawn'] ?? null, fn (Builder $q, $outline) => $q->whereRaw("ST_Contains(ST_GeomFromText(?, 4326, 'axis-order=long-lat'), sampling_sites.location)", [self::polygon($outline)]))
            ->orderBy($filters['sort'] ?? 'id', $filters['direction'] ?? (isset($filters['sort']) ? 'asc' : 'desc'))->orderByDesc('id');
    }

    /** The samples counted at the sites: normal ones that this person sees. Without a status, planned and cancelled ones do not count. @return Builder<Sample> */
    public function samples(): Builder
    {
        $filters = $this->filters();

        return Sample::query()->visibleTo($this->user())->when($filters['sample_type'] ?? null, fn (Builder $q, $type) => $q->where('samples.sample_type', $type))
            ->when($filters['sample_status'] ?? null, fn (Builder $q, $status) => $q->where('samples.status', $status)->where('samples.qc_kind', QcKind::Normal), fn (Builder $q) => $q->environmental());
    }

    /** Closed here; what was drawn is only a list of corners. */
    private static function polygon(string $outline): string
    {
        $corners = array_map(fn (string $pair) => array_map(floatval(...), explode(',', $pair)), explode(';', $outline));
        $corners[0] === end($corners) || $corners[] = $corners[0];
        foreach ($corners as [$x, $y]) {
            abs($x) <= 180 && abs($y) <= 90 || throw ValidationException::withMessages(['drawn' => ['The drawn area is outside the Earth.']]);
        }
        count($corners) >= 4 || throw ValidationException::withMessages(['drawn' => ['A drawn area needs at least three corners.']]);

        $polygon = 'POLYGON(('.implode(',', array_map(fn (array $c) => sprintf('%.7F %.7F', ...$c), $corners)).'))';
        DB::selectOne("SELECT ST_IsValid(ST_GeomFromText(?, 4326, 'axis-order=long-lat')) AS ok", [$polygon])->ok
            || throw ValidationException::withMessages(['drawn' => ['The drawn area crosses itself. Draw it again.']]);

        return $polygon;
    }
}
