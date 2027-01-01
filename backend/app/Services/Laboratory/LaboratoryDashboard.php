<?php

namespace App\Services\Laboratory;

use App\Enums\AccreditationState;
use App\Enums\LaboratoryReportState;
use App\Models\Accreditation;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\LaboratoryAuthorization;
use App\Models\LaboratoryReport;
use App\Models\User;
use App\Services\Custody\CustodyBoard;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/** What is going on in a laboratory, counted from the records each time. */
class LaboratoryDashboard
{
    public function __construct(private readonly CustodyBoard $board, private readonly LaboratoryReports $reports, private readonly Accreditations $accreditations, private readonly OrganizationSettingsService $settings) {}

    /** @return array<string, mixed> */
    public function of(User $user, Laboratory $l): array
    {
        $s = $this->settings->all(TenantContext::current()->organization());
        $today = $l->today();
        $soon = Carbon::parse($today)->addDays((int) $s['laboratory_warning_days'])->toDateString();
        $instruments = $l->instruments()->where('operational_status', '!=', 'retired')->orderBy('name')->get();
        $due = $instruments->filter(fn (Instrument $i) => $i->next_calibration_date !== null && $i->next_calibration_date->toDateString() <= $soon);
        $authorizations = LaboratoryAuthorization::query()->where('laboratory_id', $l->id)->whereNull('ended_at')->whereNotNull('valid_until')->whereDate('valid_until', '>=', $today)->whereDate('valid_until', '<=', $soon)->whereHas('member', fn ($q) => $q->whereNull('ended_at'))->with(['member.user:id,name', 'method'])->orderBy('valid_until')->get();
        $certificates = $this->accreditations->of([$l->id])->get($l->id, collect())->map(fn (Accreditation $a) => ['id' => $a->id, 'body' => $a->body->name, 'certificate_number' => $a->certificate_number, 'state' => $this->accreditations->state($a, $today)->value, 'on' => $a->expires_on?->toDateString()]);

        return [
            'samples' => array_intersect_key($this->board->of($user, $l, [])['counts'], array_flip(['to_receive', 'in_storage', 'in_analysis', 'holding'])),
            'instruments' => $l->instruments()->toBase()->selectRaw('operational_status, count(*) as n')->groupBy('operational_status')->pluck('n', 'operational_status')->all(),
            'calibration' => $due->sortBy('next_calibration_date')->map(fn (Instrument $i) => ['id' => $i->id, 'name' => $i->name, 'on' => $i->next_calibration_date->toDateString(), 'late' => $i->calibrationIsLate($today)])->values()->all(),
            'without_interval' => $instruments->whereNull('calibration_interval_days')->whereNull('next_calibration_date')->count(),
            'authorizations' => $authorizations->map(fn (LaboratoryAuthorization $a) => ['id' => $a->id, 'name' => $a->member->personName(), 'method' => $a->method->code, 'on' => $a->valid_until->toDateString()])->all(),
            'accreditation' => $certificates->whereIn('state', [AccreditationState::EndsSoon->value, AccreditationState::Expired->value, AccreditationState::NotChecked->value])->values()->all(),
            'reports_to_review' => LaboratoryReport::query()->visibleTo($user)->where('laboratory_id', $l->id)->whereIn('state', LaboratoryReportState::TO_REVIEW)->count(),
            'turnaround' => [...$this->reports->median($l, (int) $s['laboratory_median_reports']), 'enough' => (int) $s['laboratory_median_reports']],
            'today' => $today, 'warning_days' => (int) $s['laboratory_warning_days'],
        ];
    }
}
