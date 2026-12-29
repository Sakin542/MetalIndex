<?php

namespace App\Services\Samples;

use App\Enums\LaboratoryStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Models\Sample;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/** The numbers above a list. Quality control samples are counted apart: they say nothing about the environment. */
class SampleNumbers
{
    public function __construct(private readonly OrganizationSettingsService $settings) {}

    /** @param  Builder<Sample>  $rows  Visible to the person, not sorted  @return array<string, mixed> */
    public function of(Builder $rows): array
    {
        $settings = $this->settings->all(TenantContext::current()->organization());
        $groups = (clone $rows)->toBase()->selectRaw('status, sample_type, qc_kind, COUNT(*) AS n')->groupBy('status', 'sample_type', 'qc_kind')->get();
        $statuses = fn (array $of) => array_column($of, 'value');
        $real = $groups->where('qc_kind', QcKind::Normal->value)->whereNotIn('status', $statuses([SampleStatus::Planned, SampleStatus::Cancelled]));
        $holding = (clone $rows)->toBase()->whereNotNull('holding_ends_at')
            ->selectRaw('SUM(CASE WHEN holding_ends_at < ? THEN 1 ELSE 0 END) AS ended, SUM(CASE WHEN holding_ends_at >= ? AND holding_ends_at <= ? THEN 1 ELSE 0 END) AS soon', [now('UTC'), now('UTC'), now('UTC')->addHours((int) $settings['holding_warning_hours'])])->first();

        return [
            'total' => (int) $real->sum('n'), 'planned' => (int) $groups->where('status', SampleStatus::Planned->value)->sum('n'),
            'quality_control' => (int) $groups->where('qc_kind', '!=', QcKind::Normal->value)->whereNotIn('status', $statuses([SampleStatus::Planned, SampleStatus::Cancelled]))->sum('n'),
            'collected_today' => (clone $rows)->environmental()->collectedToday($settings['timezone'])->count(),
            'waiting' => (int) $groups->whereIn('status', $statuses([SampleStatus::Collected, SampleStatus::Stored]))->sum('n'),
            'holding_soon' => (int) $holding->soon, 'holding_over' => (int) $holding->ended,
            'problems' => (int) $groups->whereIn('status', $statuses(SampleStatus::PROBLEMS))->sum('n'),
            'by_status' => array_map(fn (SampleStatus $s) => (int) $groups->where('status', $s->value)->sum('n'), array_column(SampleStatus::cases(), null, 'value')),
            'by_laboratory' => array_map(fn (LaboratoryStatus $l) => (int) $groups->whereIn('status', $statuses($l->statuses()))->sum('n'), array_column(LaboratoryStatus::cases(), null, 'value')),
            'by_type' => (object) $real->groupBy('sample_type')->map(fn ($g) => (int) $g->sum('n'))->all(),
            'timezone' => $settings['timezone'], 'today' => now($settings['timezone'])->toDateString(),
        ];
    }
}
