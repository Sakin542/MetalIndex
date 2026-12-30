<?php

namespace App\Services\Field;

use App\Enums\FieldSiteStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\VisitStatus;
use App\Models\FieldNote;
use App\Models\FieldSession;
use App\Models\FieldSignature;
use App\Models\FieldSyncRecord;
use App\Models\FieldValidationResult;
use App\Models\FieldVisitSite;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Services\Projects\ProjectPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The field work of a project at one look. The number of queries does not depend on the number of visits. */
class FieldMonitor
{
    /** Finished visits stay in the list for so long. */
    private const DAYS = 14;

    private const MOST = 100;

    public function __construct(private readonly ProjectPlan $calendar) {}

    /** @return array<string, mixed> */
    public function of(Project $project): array
    {
        $today = Carbon::parse($this->calendar->today());
        $visits = SamplingVisit::query()->whereHas('plan', fn ($q) => $q->where('project_id', $project->id))
            ->where(fn ($q) => $q->where('status', VisitStatus::InProgress)->orWhere('finished_at', '>=', now()->subDays(self::DAYS))
                ->orWhere(fn ($open) => $open->whereIn('status', VisitStatus::open())->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today))
                ->orWhereIn('id', FieldSyncRecord::query()->where('project_id', $project->id)->where('status', 'held')->select('sampling_visit_id')))
            ->with(['plan:id,organization_id,project_id,name,version_number', 'team.user:id,name'])->orderByRaw('finished_at is not null')->orderByDesc('start_date')->orderByDesc('id')->limit(self::MOST)->get();
        $ids = $visits->modelKeys();

        $points = SamplingPlanPoint::query()->used()->whereIn('sampling_plan_id', $visits->pluck('sampling_plan_id')->unique())->whereNotNull('sampling_site_id')->get(['id', 'organization_id', 'sampling_plan_id', 'sampling_site_id'])->groupBy('sampling_plan_id');
        $progress = FieldVisitSite::query()->whereIn('sampling_visit_id', $ids)->get()->groupBy('sampling_visit_id');
        $proposed = SamplingSite::query()->whereIn('proposed_in_visit_id', $ids)->whereNull('proposal_decided_at')->toBase()->selectRaw('proposed_in_visit_id, count(*) as n')->groupBy('proposed_in_visit_id')->pluck('n', 'proposed_in_visit_id');
        $samples = Sample::query()->whereIn('sampling_visit_id', $ids)->whereNot('status', SampleStatus::Cancelled)->toBase()
            ->selectRaw('sampling_visit_id, sampling_site_id, status, qc_kind, count(*) as n')->groupBy('sampling_visit_id', 'sampling_site_id', 'status', 'qc_kind')->get()->groupBy('sampling_visit_id');
        $problems = FieldValidationResult::query()->whereIn('sampling_visit_id', $ids)->toBase()
            ->selectRaw("sampling_visit_id, level, sum(case when level = 'warning' and reason is not null then 0 else 1 end) as n")->groupBy('sampling_visit_id', 'level')->get()->groupBy('sampling_visit_id');
        $notes = FieldNote::query()->whereIn('sampling_visit_id', $ids)->where('mark', 'problem')->whereNull('closed_at')->toBase()->selectRaw('sampling_visit_id, count(*) as n')->groupBy('sampling_visit_id')->pluck('n', 'sampling_visit_id');
        $signed = FieldSignature::query()->whereIn('sampling_visit_id', $ids)->where('status', 'valid')->orderBy('id')->get(['id', 'organization_id', 'sampling_visit_id', 'role', 'printed_name', 'user_id', 'signed_at'])->groupBy('sampling_visit_id');
        $phones = FieldSession::query()->whereIn('sampling_visit_id', $ids)->with(['user:id,name', 'device'])->get()->groupBy('sampling_visit_id');
        $sent = FieldSyncRecord::query()->whereIn('sampling_visit_id', $ids)->whereIn('status', ['held', 'attention'])->toBase()->selectRaw('sampling_visit_id, status, count(*) as n')->groupBy('sampling_visit_id', 'status')->get()->groupBy('sampling_visit_id');
        $time = fn (?Carbon $at) => $at?->toIso8601String();

        return [
            'project' => $project->only(['id', 'name', 'project_code']),
            'visits' => $visits->map(function (SamplingVisit $v) use ($points, $progress, $proposed, $samples, $problems, $notes, $signed, $phones, $sent, $time) {
                $its = ($points[$v->sampling_plan_id] ?? collect())->when($v->point_ids !== null, fn (Collection $c) => $c->whereIn('id', $v->point_ids));
                $rows = $samples[$v->id] ?? collect();
                $state = ($progress[$v->id] ?? collect())->countBy(fn (FieldVisitSite $p) => $p->status->value);
                $level = ($problems[$v->id] ?? collect())->pluck('n', 'level');
                $counts = ($sent[$v->id] ?? collect())->pluck('n', 'status');
                $taken = $rows->where('status', '!=', SampleStatus::Planned->value);

                return [
                    'id' => $v->id, 'plan' => $v->plan->only(['id', 'name', 'version_number']), 'start_date' => $v->start_date->toDateString(), 'end_date' => $v->end_date->toDateString(), 'status' => $v->status->value,
                    'started_at' => $time($v->started_at), 'paused_at' => $time($v->paused_at), 'finished_at' => $time($v->finished_at), 'locked_at' => $time($v->locked_at),
                    'team' => $v->team->map(fn ($m) => ['id' => $m->user_id, 'name' => $m->user->name, 'is_leader' => $m->is_leader])->all(),
                    'sites' => [
                        'total' => collect([...$its->pluck('sampling_site_id'), ...($progress[$v->id] ?? collect())->pluck('sampling_site_id'), ...$rows->pluck('sampling_site_id')])->filter()->unique()->count(),
                        'done' => $state[FieldSiteStatus::Done->value] ?? 0, 'skipped' => $state[FieldSiteStatus::Skipped->value] ?? 0, 'to_approve' => (int) ($proposed[$v->id] ?? 0),
                    ],
                    // The plan asks for one sample at each point; blanks and duplicates are counted beside them.
                    'samples' => ['planned' => $its->count(), 'collected' => (int) $taken->where('qc_kind', QcKind::Normal->value)->sum('n'), 'qc' => (int) $taken->where('qc_kind', '!=', QcKind::Normal->value)->sum('n')],
                    'problems' => ['errors' => (int) ($level['error'] ?? 0), 'warnings' => (int) ($level['warning'] ?? 0), 'reported' => (int) ($notes[$v->id] ?? 0)],
                    'signatures' => ($signed[$v->id] ?? collect())->map(fn (FieldSignature $s) => ['role' => $s->role, 'printed_name' => $s->printed_name, 'verified' => $s->user_id !== null, 'signed_at' => $time($s->signed_at)])->all(),
                    'phones' => self::phones($phones[$v->id] ?? collect()), 'held' => (int) ($counts['held'] ?? 0), 'attention' => (int) ($counts['attention'] ?? 0),
                ];
            })->all(),
            // Where the newest samples were taken. Never where a person is.
            'points' => Sample::query()->whereIn('sampling_visit_id', $ids)->whereNotNull('latitude')->whereNotIn('status', [SampleStatus::Planned, SampleStatus::Cancelled])->latest('collected_at')->latest('id')->limit(50)
                ->get(['id', 'organization_id', 'sampling_visit_id', 'sample_code', 'latitude', 'longitude', 'collected_at', 'entered_at', 'gps_source'])
                ->map(fn (Sample $s) => ['id' => $s->id, 'sample_code' => $s->sample_code, 'visit_id' => $s->sampling_visit_id, 'latitude' => (float) $s->latitude, 'longitude' => (float) $s->longitude, 'collected_at' => $time($s->collected_at), 'received_at' => $time($s->entered_at), 'gps_source' => $s->gps_source])->all(),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /** @param  Collection<int, FieldSession>  $sessions  With user and device  @return list<array<string, mixed>> */
    public static function phones(Collection $sessions): array
    {
        return $sessions->map(fn (FieldSession $s) => [
            'device_id' => $s->field_device_id, 'device' => $s->device->name, 'user' => $s->user->only(['id', 'name']), 'prepared_at' => $s->prepared_at->toIso8601String(), 'last_sync_at' => $s->last_sync_at?->toIso8601String(),
            'waiting' => $s->waiting, 'drafts' => $s->drafts, 'signed_out' => $s->device->blocked_at !== null,
        ])->values()->all();
    }
}
