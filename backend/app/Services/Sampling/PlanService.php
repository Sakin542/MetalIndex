<?php

namespace App\Services\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\SamplingPlanStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingPlanZone;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sampling\Shapes;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

/** The plan itself: draft, zones, approval, versions, archive. Points: PlanPoints. Visits: Visits. */
class PlanService
{
    public function __construct(private readonly ProjectHistory $history) {}

    /** @param  array<string, mixed>  $values */
    public function create(User $actor, Project $project, array $values): SamplingPlan
    {
        return ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $values) {
            $plan = (new SamplingPlan)->fill($values);
            $plan->project_id = $project->getKey();
            $plan->created_by = $actor->getKey();
            $this->useStudyArea($project, $plan);
            [, $new] = $this->history->changes($plan);
            $plan->save();
            $this->history->add($plan, 'plan_created', "Created the sampling plan {$plan->name}", null, $new);

            return $plan;
        }, (new SamplingPlan)->fill(['project_id' => $project->getKey()]));
    }

    /** @param  array<string, mixed>  $values  @param  bool  $removePoints  Said yes to losing the points when the method changes */
    public function update(User $actor, SamplingPlan $plan, array $values, int $version, bool $removePoints): SamplingPlan
    {
        return $this->change($actor, $plan, 'update', function (Project $project, SamplingPlan $plan) use ($values, $version, $removePoints) {
            $plan->requireVersion($version);
            $plan->fill($values);
            // Read again when it is chosen again: the study area may have changed.
            array_key_exists('area_source', $values) && $this->useStudyArea($project, $plan);
            // MySQL keeps the keys of JSON in its own order, which is no change.
            foreach (['area', 'line', 'settings', 'seasons', 'field_requirements'] as $key) {
                $plan->isDirty($key) && $plan->getAttribute($key) == $plan->getOriginal($key) && $plan->setRawAttributes([...$plan->getAttributes(), $key => $plan->getRawOriginal($key)]);
            }
            if ($plan->isDirty('method') && $plan->points()->exists()) {
                $removePoints || throw new HttpResponseException(ApiResponse::error('Another method starts again: the points of this plan and their decisions will be removed.', 409, code: 'points_removed'));
                self::removePoints($plan);
            }
            [$before, $after] = $this->history->changes($plan);
            if ($plan->isDirty()) {
                $plan->save();
                $this->history->add($plan, 'plan_updated', "Changed the sampling plan {$plan->name}", $before, $after);
            }
        });
    }

    /** The whole list of strata or exclusion zones. @param  list<array<string, mixed>>  $zones  name, geometry, reason or weight */
    public function saveZones(User $actor, SamplingPlan $plan, string $kind, array $zones, int $version): SamplingPlan
    {
        return $this->change($actor, $plan, 'update', function (Project $project, SamplingPlan $plan) use ($kind, $zones, $version) {
            $plan->requireVersion($version);
            count($zones) <= Shapes::MAX_ZONES || throw ValidationException::withMessages(['zones' => ['A plan can have '.Shapes::MAX_ZONES.' zones of each kind at most.']]);
            $names = array_map(fn (array $zone) => mb_strtolower($zone['name']), $zones);
            $kind === 'stratum' && count(array_unique($names)) < count($names) && throw ValidationException::withMessages(['zones' => ['Every stratum needs its own name.']]);

            $relation = $kind === 'stratum' ? $plan->strata() : $plan->exclusions();
            $before = $relation->pluck('name')->implode(', ');
            $relation->get()->each->delete();
            foreach ($zones as $position => $zone) {
                $plan->{$kind === 'stratum' ? 'strata' : 'exclusions'}()->save(new SamplingPlanZone([...$zone, 'kind' => $kind, 'position' => $position]));
            }
            $plan->version++; // an older form is refused
            $plan->save();
            $what = $kind === 'stratum' ? 'strata' : 'exclusion zones';
            $this->history->add($plan, 'plan_zones_changed', "Changed the {$what} of {$plan->name}", [$what => $before], [$what => implode(', ', array_column($zones, 'name'))]);
        });
    }

    /** From now on its method, settings and points are locked. An approved earlier version is superseded. */
    public function approve(User $actor, SamplingPlan $plan, int $version): SamplingPlan
    {
        return $this->change($actor, $plan, 'managePlan', function (Project $project, SamplingPlan $plan) use ($actor, $version) {
            $plan->requireVersion($version);
            $counts = $plan->points()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $open = (int) ($counts[PlanPointStatus::Suggested->value] ?? 0);
            match (true) {
                $plan->runs()->whereIn('status', ['queued', 'running'])->exists() => throw ApiException::conflict('Points are being generated. Wait until that is done.'),
                PlanGeneration::outdated($plan) => throw ApiException::unprocessable('The area, zones or settings changed after the points were made. Generate the points again before you approve.'),
                $open > 0 => throw ApiException::unprocessable($open.($open === 1 ? ' point has' : ' points have').' no decision yet. Accept, move, replace or reject every point first.'),
                ($counts[PlanPointStatus::Accepted->value] ?? 0) === 0 => throw ApiException::unprocessable('A plan needs at least one accepted point.'),
                default => null,
            };
            foreach ($plan->versions()->where('status', SamplingPlanStatus::Approved)->get() as $earlier) {
                $earlier->status = SamplingPlanStatus::Superseded;
                $earlier->save();
                $this->history->add($earlier, 'plan_superseded', "{$earlier->name}: version {$earlier->version_number} was replaced by version {$plan->version_number}");
            }
            $plan->status = SamplingPlanStatus::Approved;
            $plan->approved_by = $actor->getKey();
            $plan->approved_at = now();
            $plan->save();
            $this->history->add($plan, 'plan_approved', "Approved {$plan->name}, version {$plan->version_number}, with {$counts[PlanPointStatus::Accepted->value]} points");
        });
    }

    /** A draft with the same area, settings and points. The old version stays as it is, with its visits. */
    public function newVersion(User $actor, SamplingPlan $plan, string $reason): SamplingPlan
    {
        return ProjectTransaction::run($actor, $plan->project, 'update', function (Project $project, SamplingPlan $plan) use ($actor, $reason) {
            $plan->status !== SamplingPlanStatus::Draft || throw ApiException::conflict('This plan is still a draft. Change it directly.');
            $draft = $plan->versions()->where('status', SamplingPlanStatus::Draft)->first();
            $draft === null || throw new HttpResponseException(ApiResponse::error("Version {$draft->version_number} is already a draft. Continue with that one.", 409, code: 'draft_exists', data: ['id' => $draft->id]));

            $copy = $plan->replicate(['status', 'status_before_archive', 'approved_by', 'approved_at', 'version', 'created_by']);
            $copy->root_plan_id = $plan->root_plan_id ?? $plan->id;
            $copy->version_number = 1 + (int) $plan->versions()->max('version_number');
            $copy->version_note = $reason;
            $copy->status = SamplingPlanStatus::Draft;
            $copy->created_by = $actor->getKey();
            $copy->version = 1;
            $copy->save();
            foreach ([...$plan->strata, ...$plan->exclusions] as $zone) {
                $copy->strata()->save($zone->replicate());
            }
            $run = $plan->pointsRun()->first();
            $run === null || $copy->runs()->save($run->replicate());
            $points = $plan->points()->orderBy('id')->get();
            SamplingPlanPoint::insertFor($copy, $points->map(fn (SamplingPlanPoint $p) => [...$p->getAttributes(), 'replaces_point_id' => null])->all());
            $ids = $copy->points()->pluck('id', 'label');
            $labels = $points->pluck('label', 'id');
            foreach ($points->whereNotNull('replaces_point_id') as $point) {
                $copy->points()->whereKey($ids[$point->label])->update(['replaces_point_id' => $ids[$labels[$point->replaces_point_id]]]);
            }
            $this->history->add($copy, 'plan_version_created', "Started version {$copy->version_number} of {$copy->name}", reason: $reason);

            return $copy;
        }, $plan);
    }

    public function archive(User $actor, SamplingPlan $plan, ?string $reason): SamplingPlan
    {
        return ProjectTransaction::run($actor, $plan->project, 'managePlan', function (Project $project, SamplingPlan $plan) use ($reason) {
            $plan->status !== SamplingPlanStatus::Archived || throw ApiException::conflict('This plan is already archived.');
            $plan->runs()->whereIn('status', ['queued', 'running'])->get()->each->update(['status' => 'cancelled', 'finished_at' => now()]);
            $plan->status_before_archive = $plan->status;
            $plan->status = SamplingPlanStatus::Archived;
            $plan->save();
            $this->history->add($plan, 'plan_archived', "Archived {$plan->name}, version {$plan->version_number}", reason: $reason);

            return $plan;
        }, $plan);
    }

    public function restore(User $actor, SamplingPlan $plan): SamplingPlan
    {
        return ProjectTransaction::run($actor, $plan->project, 'managePlan', function (Project $project, SamplingPlan $plan) {
            $plan->status === SamplingPlanStatus::Archived || throw ApiException::conflict('This plan is not archived.');
            $status = $plan->status_before_archive ?? SamplingPlanStatus::Draft;
            $taken = fn (SamplingPlanStatus $status) => $plan->versions()->where('status', $status)->exists();
            $status === SamplingPlanStatus::Draft && $taken($status) && throw ApiException::conflict('Another version of this plan is a draft. Archive it first.');
            // Only one version is in force.
            $plan->status = $status === SamplingPlanStatus::Approved && $taken($status) ? SamplingPlanStatus::Superseded : $status;
            $plan->status_before_archive = null;
            $plan->save();
            $this->history->add($plan, 'plan_restored', "Restored {$plan->name}, version {$plan->version_number}");

            return $plan;
        }, $plan);
    }

    /** Visits then mean all points again. Call it with the project locked. */
    public static function removePoints(SamplingPlan $plan): void
    {
        $plan->points()->update(['replaces_point_id' => null]);
        $plan->points()->delete();
        $plan->visits()->whereNotNull('point_ids')->update(['point_ids' => null]);
    }

    public static function requireDraft(SamplingPlan $plan): void
    {
        $plan->status === SamplingPlanStatus::Draft || throw new ApiException(match ($plan->status) {
            SamplingPlanStatus::Archived => 'This plan is archived. Restore it first.',
            default => 'This plan was approved, so its method, settings and points are locked. Start a new version to change them.',
        }, 409, errorCode: 'plan_locked');
    }

    /** A change to a draft. @param  \Closure(Project, SamplingPlan): void  $change */
    private function change(User $actor, SamplingPlan $plan, string $ability, \Closure $change): SamplingPlan
    {
        return ProjectTransaction::run($actor, $plan->project, $ability, function (Project $project, SamplingPlan $plan) use ($change) {
            self::requireDraft($plan);
            $change($project, $plan);

            return $plan;
        }, $plan);
    }

    private function useStudyArea(Project $project, SamplingPlan $plan): void
    {
        if ($plan->area_source === 'study_area') {
            $plan->area = $project->studyArea()->first()?->boundary ?? throw ValidationException::withMessages(['area_source' => ['The study area of this project has no outline yet. Draw or upload the area here.']]);
        }
    }
}
