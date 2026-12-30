<?php

namespace App\Services\Field;

use App\Enums\FieldSiteStatus;
use App\Enums\SampleStatus;
use App\Enums\SamplingPlanStatus;
use App\Enums\SiteStatus;
use App\Enums\VisitStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\FieldSignature;
use App\Models\FieldVisitSite;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Research\Notifier;
use App\Services\Samples\SampleChecks;
use App\Services\Sites\SiteService;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** The course of a visit: start, pause, the state of each site, finish, reopen, and sites that are proposed on the way. */
class FieldVisits
{
    public function __construct(
        private readonly ProjectHistory $history, private readonly FieldLive $live, private readonly FieldChecks $checks,
        private readonly SiteService $sites, private readonly Notifier $notifier,
    ) {}

    /** @param  'start'|'pause'|'resume'  $action  @param  Carbon  $at  On the clock of the phone */
    public function run(User $actor, SamplingVisit $visit, string $action, Carbon $at): SamplingVisit
    {
        return $this->change($actor, $visit, 'collect', 'visit', function (SamplingVisit $visit) use ($action, $at) {
            in_array($visit->status, VisitStatus::open(), true) || throw ApiException::conflict("This visit is {$visit->status->label()}, so the field work cannot go on. A Project Manager can reopen it.");
            $before = $visit->only(['started_at', 'paused_at', 'status']);
            match ($action) {
                // Two people of the team can start it on their own phones: the first one counts.
                'start', 'resume' => $visit->fill(['status' => VisitStatus::InProgress])->forceFill(['started_at' => $visit->started_at ?? self::atMost($at), 'paused_at' => null]),
                'pause' => $visit->started_at === null ? throw ApiException::conflict('Start the visit first.') : $visit->forceFill(['paused_at' => $visit->paused_at ?? self::atMost($at)]),
            };
            if ($visit->isDirty()) {
                $visit->save();
                $what = $before['started_at'] === null ? 'started' : ($action === 'pause' ? 'paused' : 'went on with');
                $this->say($visit, "field_visit_{$action}", ucfirst($what).' the field work');
            }
        });
    }

    public function progress(User $actor, SamplingVisit $visit, SamplingSite $site, FieldSiteStatus $status, ?string $reason, Carbon $at): FieldVisitSite
    {
        $saved = null;
        $this->change($actor, $visit, 'collect', 'site', function (SamplingVisit $visit) use ($actor, $site, $status, $reason, $at, &$saved) {
            $visit->requireUnlocked();
            FieldChecks::sites($visit)->contains($site) || throw ValidationException::withMessages(['site' => ['This site does not belong to the visit.']]);
            $status !== FieldSiteStatus::Skipped || trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why the site was skipped.']]);
            $saved = $visit->siteProgress()->where('sampling_site_id', $site->id)->first() ?? new FieldVisitSite(['project_id' => $visit->projectId(), 'sampling_visit_id' => $visit->id, 'sampling_site_id' => $site->id]);
            $old = $saved->exists ? $saved->status : FieldSiteStatus::NotStarted;
            // Written down before what another phone sent already: it is kept in the history only.
            if ($saved->exists && $saved->changed_at->gt($at)) {
                $status === $old || $this->history->add($site, 'field_site_status', "{$site->site_code}: {$status->label()} (arrived after a newer entry, so the site stays {$old->label()})", null, ['status' => $status->label()], $reason);

                return;
            }
            $saved->fill(['status' => $status, 'reason' => $status === FieldSiteStatus::Skipped ? $reason : null, 'changed_at' => self::atMost($at), 'user_id' => $actor->id])->save();
            $status === $old || $this->history->add($site, 'field_site_status', "{$site->site_code}: {$status->label()} in the visit of {$visit->start_date->toDateString()}", ['status' => $old->label()], ['status' => $status->label()], $saved->reason);
        });

        return $saved;
    }

    /** @param  array<string, mixed>  $values  See SiteRules::columns() */
    public function propose(User $actor, SamplingVisit $visit, string $uuid, array $values, string $reason): SamplingSite
    {
        $site = null;
        $this->change($actor, $visit, 'collect', 'site', function (SamplingVisit $visit, Project $project) use ($actor, $uuid, $values, $reason, &$site) {
            $visit->requireUnlocked();
            $site = SamplingSite::query()->withTrashed()->where('field_uuid', $uuid)->first();
            if ($site !== null) {
                return;
            }
            (float) $values['latitude'] === 0.0 && (float) $values['longitude'] === 0.0 && throw ValidationException::withMessages(['latitude' => ['0, 0 is not the place of a site.']]);
            $site = $this->sites->add($actor, $project, $values, [], 'site_proposed', 'Proposed the site');
            $site->forceFill(['site_status' => SiteStatus::Proposed, 'field_uuid' => $uuid, 'proposed_in_visit_id' => $visit->id, 'proposal_reason' => $reason])->save();
            foreach ($project->activeManagers()->whereKeyNot($actor->id)->get() as $manager) {
                $this->notifier->send($manager, 'field_decision', 'A new site was proposed in the field', "{$site->site_code} {$site->site_name}: {$reason}", "/dashboard/field/visits/{$visit->id}");
            }
        });

        return $site;
    }

    /** @param  ?int  $insteadId  For a refused site with samples: where they belong */
    public function decideSite(User $actor, SamplingVisit $visit, SamplingSite $site, bool $approve, ?string $reason, ?int $insteadId): SamplingSite
    {
        $this->change($actor, $visit, 'manageField', 'site', function (SamplingVisit $visit, Project $project) use ($actor, &$site, $approve, $reason, $insteadId) {
            $site = SamplingSite::query()->where('proposed_in_visit_id', $visit->id)->findOrFail($site->id);
            $site->site_status === SiteStatus::Proposed || throw ApiException::conflict('This site was decided already.');
            $approve || trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why the site is not approved.']]);
            $site->forceFill(['proposal_decided_by' => $actor->id, 'proposal_decided_at' => now(), 'proposal_decision_reason' => $reason]);
            if (! $approve) {
                $visit->requireUnlocked();
                $this->moveSamples($visit, $project, $site, $insteadId, $reason);
                $visit->siteProgress()->where('sampling_site_id', $site->id)->get()->each->delete();
            }
            $site->forceFill($approve ? ['site_status' => SiteStatus::Active] : ['site_status' => SiteStatus::Archived, 'status_before_archive' => SiteStatus::Inactive])->save();
            $this->history->add($site, $approve ? 'site_approved' : 'site_refused', ($approve ? 'Approved' : 'Did not approve')." the proposed site {$site->site_code} {$site->site_name}", reason: $reason);
            $site->created_by === null || $site->created_by === $actor->id || $this->notifier->send($site->creator()->firstOrFail(), 'field_decision', $approve ? 'Your site was approved' : 'Your site was not approved', "{$site->site_code} {$site->site_name}".($reason === null ? '' : ": {$reason}"), "/dashboard/sites/{$site->id}");
        });

        return $site;
    }

    private function moveSamples(SamplingVisit $visit, Project $project, SamplingSite $from, ?int $insteadId, string $reason): void
    {
        $samples = Sample::query()->where('sampling_site_id', $from->id)->whereNot('status', SampleStatus::Cancelled)->get();
        if ($samples->isEmpty()) {
            return;
        }
        $to = $insteadId === null ? null : SamplingSite::query()->where('project_id', $project->id)->current()->find($insteadId);
        $to !== null || throw ValidationException::withMessages(['replace_with' => ["{$samples->count()} ".($samples->count() === 1 ? 'sample was' : 'samples were').' taken there. Choose the site they belong to.']]);
        foreach ($samples as $sample) {
            $sample->sampling_site_id = $to->id;
            app(SampleChecks::class)->complete($sample);
            $sample->save();
            $this->history->add($sample, 'sample_updated', "Changed the site of {$sample->sample_code}, because {$from->site_code} was not approved", ['site' => $from->site_code], ['site' => $to->site_code], $reason);
        }
    }

    /** @param  array<string, string>  $reasons  "rule@ref" => why */
    public function finish(User $actor, SamplingVisit $visit, Carbon $at, array $reasons, ?int $deviceId = null): SamplingVisit
    {
        return $this->change($actor, $visit, 'collect', 'visit', function (SamplingVisit $visit) use ($at, $reasons, $deviceId) {
            $visit->requireUnlocked();
            $visit->started_at !== null || throw ApiException::conflict('Start the visit first.');
            in_array($visit->status, [VisitStatus::Missed, VisitStatus::Cancelled], true) && throw ApiException::conflict("This visit is {$visit->status->label()}.");
            $given = array_filter(array_map(trim(...), [...($visit->field_reasons ?? []), ...$reasons]), fn (string $r) => $r !== '');
            ksort($given); // MySQL keeps the keys of JSON in its own order
            $visit->field_reasons = $given == ($visit->getOriginal('field_reasons') ?? []) ? $visit->getOriginal('field_reasons') : ($given ?: null);
            $this->requireReady($visit, $deviceId);
            if ($visit->finished_at === null || $visit->isDirty()) {
                $isNew = $visit->finished_at === null;
                $visit->forceFill(['finished_at' => $visit->finished_at ?? self::atMost($at), 'paused_at' => null, 'status' => VisitStatus::Completed])->save();
                $this->say($visit, 'field_visit_finish', $isNew ? 'Finished the field work' : 'Changed the reasons of the field work');
            }
        });
    }

    /** @param  ?int  $deviceId  The phone that finishes sends everything older first: what still waits there is the signature. */
    public function requireReady(SamplingVisit $visit, ?int $deviceId = null): void
    {
        $open = FieldChecks::blocking(array_filter($this->checks->of($visit), fn (array $r) => $r['rule'] !== "waiting_{$deviceId}"));
        $open === [] || throw new HttpResponseException(ApiResponse::error('The visit is not complete yet: '.count($open).' '.(count($open) === 1 ? 'problem' : 'problems').' to solve.', 422, code: 'visit_not_ready', data: ['problems' => array_slice($open, 0, 200)]));
    }

    /** The signatures stay, but they are about the older record. */
    public function reopen(User $actor, SamplingVisit $visit, string $reason): SamplingVisit
    {
        return $this->change($actor, $visit, 'manageField', 'visit', function (SamplingVisit $visit) use ($reason) {
            $visit->finished_at !== null || throw ApiException::conflict('This visit is not finished, so there is nothing to reopen.');
            FieldSignature::query()->where('sampling_visit_id', $visit->id)->where('status', 'valid')->get()->each->update(['status' => 'replaced']);
            $visit->forceFill(['status' => VisitStatus::InProgress, 'finished_at' => null, 'locked_at' => null, 'reopened_at' => now(), 'reopen_reason' => $reason, 'field_revision' => $visit->field_revision + 1, 'record_pdf_status' => null])->save();
            $this->say($visit, 'field_visit_reopen', 'Reopened the field work', $reason);
        });
    }

    /** @param  Closure(SamplingVisit, Project): void  $change */
    private function change(User $actor, SamplingVisit $visit, string $ability, string $type, Closure $change): SamplingVisit
    {
        return ProjectTransaction::run($actor, $visit->plan->project, $ability, function (Project $project, SamplingVisit $visit) use ($type, $change) {
            $visit->plan->status !== SamplingPlanStatus::Archived || throw ApiException::conflict('This plan is archived. Restore it before you change its visits.');
            $change($visit, $project);
            $this->live->note($visit, $type);

            return $visit;
        }, $visit);
    }

    private function say(SamplingVisit $visit, string $action, string $what, ?string $reason = null): void
    {
        $this->history->add($visit->plan, $action, "{$what} of the visit of {$visit->start_date->toDateString()} ({$visit->plan->name})", reason: $reason);
    }

    /** A phone whose clock is ahead does not write the future. */
    public static function atMost(Carbon $at): Carbon
    {
        return ($at->isFuture() ? now() : $at)->copy()->utc();
    }
}
