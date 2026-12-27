<?php

namespace App\Http\Requests\Site;

use App\Enums\SitePurpose;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Http\Requests\ApiListRequest;
use App\Models\Project;
use App\Models\SamplingSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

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
            // Registered between these days.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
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
            ->when($filters['from'] ?? null, fn (Builder $q, $day) => $q->where('created_at', '>=', "{$day} 00:00:00"))
            ->when($filters['to'] ?? null, fn (Builder $q, $day) => $q->where('created_at', '<=', "{$day} 23:59:59"))
            ->orderBy($filters['sort'] ?? 'id', $filters['direction'] ?? (isset($filters['sort']) ? 'asc' : 'desc'))->orderByDesc('id');
    }
}
