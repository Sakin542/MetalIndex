<?php

namespace App\Http\Requests\Samples;

use App\Enums\LaboratoryStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Http\Requests\ApiListRequest;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Samples\HoldingTimes;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** The list of samples, the status board, the numbers above them and the export: all with the same filters. */
class ListSamplesRequest extends ApiListRequest
{
    public const SORTS = ['sample_code', 'field_code', 'sample_type', 'status', 'collected', 'holding_ends_at', 'created_at', 'updated_at', 'site', 'depth'];

    protected function filterRules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'], 'sampling_site_id' => ['nullable', 'integer'], 'sampling_visit_id' => ['nullable', 'integer'], 'collected_by' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'sample_type' => ['nullable', Rule::in(['water', ...array_column(SampleType::cases(), 'value')])],
            // One status, or several with commas between them.
            'status' => ['nullable', 'string', 'max:200', function (string $name, mixed $value, \Closure $fail) {
                array_diff(explode(',', (string) $value), array_column(SampleStatus::cases(), 'value')) === [] || $fail('This status does not exist.');
            }],
            // Worked out from the status, see LaboratoryStatus.
            'laboratory' => ['nullable', Rule::enum(LaboratoryStatus::class)],
            'qc_kind' => ['nullable', Rule::in(['quality_control', ...array_column(QcKind::cases(), 'value')])],
            // The day at the place. "collected=today" is the day of the organization.
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'collected' => ['nullable', Rule::in(['today'])],
            // Metres.
            'depth_min' => ['nullable', 'numeric', 'between:0,12000'], 'depth_max' => ['nullable', 'numeric', 'between:0,12000'],
            'holding' => ['nullable', Rule::in(['ok', 'soon', 'over', 'none'])],
            'sort' => ['nullable', Rule::in(self::SORTS)], 'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    /** The samples this person sees, filtered. @return Builder<Sample> */
    public function matching(): Builder
    {
        $project = $this->route('project');
        $visit = $this->route('visit');
        $f = array_filter([
            ...$this->filters(), ...($project instanceof Project ? ['project_id' => $project->id] : []), ...($visit instanceof SamplingVisit ? ['sampling_visit_id' => $visit->id] : []),
        ], fn ($value) => $value !== null);
        $settings = app(OrganizationSettingsService::class)->all(TenantContext::current()->organization());
        $soon = now('UTC')->addHours((int) $settings['holding_warning_hours']);
        $notSet = app(HoldingTimes::class)->whereNotSet(...);
        $query = Sample::query()->visibleTo($this->user());
        // What only came to a laboratory of the person is on the pages of the custody.
        ProjectAccess::ofRequest($this)->limitRecords($query);

        foreach (['project_id', 'sampling_site_id', 'sampling_visit_id', 'collected_by'] as $column) {
            isset($f[$column]) && $query->where("samples.{$column}", $f[$column]);
        }

        return $query
            ->when($f['sample_type'] ?? null, fn (Builder $q, string $type) => $type === 'water' ? $q->whereIn('sample_type', array_filter(SampleType::cases(), fn (SampleType $t) => $t->isWater())) : $q->where('sample_type', $type))
            ->when($f['status'] ?? null, fn (Builder $q, string $status) => $q->whereIn('samples.status', explode(',', $status)))
            ->when($f['laboratory'] ?? null, fn (Builder $q, string $status) => $q->whereIn('samples.status', LaboratoryStatus::from($status)->statuses()))
            ->when($f['qc_kind'] ?? null, fn (Builder $q, string $kind) => $kind === 'quality_control' ? $q->whereNot('qc_kind', QcKind::Normal) : $q->where('qc_kind', $kind))
            ->when($f['from'] ?? null, fn (Builder $q, string $day) => $q->where('collection_date', '>=', $day))
            ->when($f['to'] ?? null, fn (Builder $q, string $day) => $q->where('collection_date', '<=', "{$day} 23:59:59"))
            ->when($f['collected'] ?? null, fn (Builder $q) => $q->collectedToday($settings['timezone']))
            ->when(isset($f['depth_min']), fn (Builder $q) => $q->where(fn (Builder $or) => $or->where('depth_bottom_m', '>=', (float) $f['depth_min'])->orWhere(fn (Builder $q) => $q->whereNull('depth_bottom_m')->where('depth_top_m', '>=', (float) $f['depth_min']))))
            ->when(isset($f['depth_max']), fn (Builder $q) => $q->where('depth_top_m', '<=', (float) $f['depth_max']))
            ->when($f['holding'] ?? null, fn (Builder $q, string $state) => match ($state) {
                'ok' => $q->where('holding_ends_at', '>', $soon)->whereNot($notSet), 'soon' => $q->whereBetween('holding_ends_at', [now('UTC'), $soon]), 'over' => $q->where('holding_ends_at', '<', now('UTC')),
                default => $q->whereIn('samples.status', SampleStatus::HOLDING)->where(fn (Builder $or) => $or->whereNull('holding_ends_at')->orWhere(fn (Builder $q) => $q->where('holding_ends_at', '>', $soon)->where($notSet))),
            })
            ->when($f['search'] ?? null, function (Builder $q, string $text) {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $q->where(fn (Builder $any) => $any->whereLike('sample_code', $like)->orWhereLike('samples.field_code', $like)
                    ->orWhereIn('sampling_site_id', SamplingSite::query()->withTrashed()->select('id')->where(fn (Builder $s) => $s->whereLike('site_code', $like)->orWhereLike('site_name', $like))));
            });
    }

    /** @return Builder<Sample> */
    public function rows(): Builder
    {
        $filters = $this->filters();
        $direction = $filters['direction'] ?? (isset($filters['sort']) ? 'asc' : 'desc');

        return match ($filters['sort'] ?? 'id') {
            'collected' => $this->matching()->orderBy('collection_date', $direction)->orderBy('collection_time', $direction)->orderBy('id', $direction),
            'site' => $this->matching()->orderBy(SamplingSite::query()->withTrashed()->select('site_code')->whereColumn('sampling_sites.id', 'samples.sampling_site_id')->limit(1), $direction)->orderByDesc('id'),
            'depth' => $this->matching()->orderBy('depth_top_m', $direction)->orderByDesc('id'),
            default => $this->matching()->orderBy('samples.'.($filters['sort'] ?? 'id'), $direction)->orderByDesc('id'),
        };
    }
}
