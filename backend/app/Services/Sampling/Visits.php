<?php

namespace App\Services\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\SamplingPlanStatus;
use App\Enums\VisitStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Models\SamplingVisit;
use App\Models\SamplingVisitMember;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sampling\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The visits of a plan. They can still be changed when the plan is approved. */
class Visits
{
    public function __construct(private readonly ProjectHistory $history) {}

    /** @param  array<string, mixed>  $values  @return Collection<int, SamplingVisit> */
    public function create(User $actor, SamplingPlan $plan, array $values): Collection
    {
        return ProjectTransaction::run($actor, $plan->project, 'managePlan', function (Project $project, SamplingPlan $plan) use ($actor, $values) {
            in_array($plan->status, [SamplingPlanStatus::Draft, SamplingPlanStatus::Approved], true) || throw ApiException::conflict('New visits are planned in a draft or an approved plan.');
            $this->saveSeasons($plan, $values);
            $every = $values['every'] ?? 'once';
            $days = $this->days($values['start_date'], $values['end_date']);
            $dates = Recurrence::dates($values['start_date'], $every, $values['count'] ?? null, $values['until'] ?? null, $plan->seasons ?? []);
            $dates !== [] || throw ValidationException::withMessages(['until' => ['The last day is before the first visit.']]);
            $series = count($dates) > 1 ? (string) Str::uuid() : null;
            $fields = $this->fields($project, $plan, $values);

            $visits = collect($dates)->map(function (string $date, int $position) use ($actor, $plan, $every, $days, $series, $fields, $values) {
                $visit = (new SamplingVisit)->fill([...$fields, 'series' => $series, 'series_position' => $position, 'every' => $every, 'start_date' => $date, 'end_date' => $this->plus($date, $days)]);
                $visit->created_by = $actor->getKey();
                $plan->visits()->save($visit);
                $this->saveTeam($visit, $values['members'] ?? [], $values['leader_id'] ?? null);

                return $visit;
            });
            $this->history->add($plan, 'plan_visits_added', $visits->count() === 1 ? "Planned a visit for {$plan->name} on {$dates[0]}" : "Planned {$visits->count()} visits for {$plan->name}, from {$dates[0]} to {$dates[count($dates) - 1]}");

            return $visits;
        }, $plan);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  'one'|'following'|null  $scope  Needed when the day of a repeated visit changes
     * @return Collection<int, SamplingVisit> The changed visits
     */
    public function update(User $actor, SamplingVisit $visit, array $values, int $version, ?string $scope): Collection
    {
        return $this->change($actor, $visit, 'managePlan', function (Project $project, SamplingPlan $plan, SamplingVisit $visit) use ($values, $version, $scope) {
            $visit->requireVersion($version);
            $moved = $visit->start_date->toDateString() !== $values['start_date'] || $visit->end_date->toDateString() !== $values['end_date'];
            $moved && ! in_array($visit->status, VisitStatus::open(), true) && throw ApiException::conflict('Only a planned visit, or one in progress, can be moved.');
            $following = $visit->series === null ? collect() : $plan->visits()->where('series', $visit->series)->where('series_position', '>', $visit->series_position)->where('status', VisitStatus::Planned)->orderBy('series_position')->get();
            if ($moved && $scope === null && $following->isNotEmpty()) {
                throw new HttpResponseException(ApiResponse::error('This visit is repeated. Do you want to move only this one, or this and all later ones?', 409, code: 'choose_scope', data: ['later' => $following->count()]));
            }

            $days = $this->days($values['start_date'], $values['end_date']);
            $old = $visit->start_date->toDateString();
            $fields = $this->fields($project, $plan, $values);
            $visits = $scope === 'following' ? $following->prepend($visit) : collect([$visit]);
            // Counted from the new day, like when the visits were planned.
            $dates = $scope === 'following' && $moved
                ? Recurrence::dates($values['start_date'], $visit->every, 1 + (int) $visits->max('series_position') - $visit->series_position, seasons: $plan->seasons ?? []) : [];
            foreach ($visits as $one) {
                $one->fill($fields);
                if ($moved) {
                    $date = $one === $visit ? $values['start_date'] : $dates[$one->series_position - $visit->series_position];
                    $one->fill(['start_date' => $date, 'end_date' => $this->plus($date, $days)]);
                }
                $one->version++; // also when only the team changed
                $one->save();
                $this->saveTeam($one, $values['members'] ?? [], $values['leader_id'] ?? null);
            }
            $more = $visits->count() > 1 ? ' and '.($visits->count() - 1).' later' : '';
            $this->history->add($plan, $moved ? 'plan_visit_moved' : 'plan_visit_changed', ($moved ? 'Moved' : 'Changed')." the visit of {$old}{$more} ({$plan->name})", $moved ? ['start_date' => $old] : null, $moved ? ['start_date' => $values['start_date']] : null);

            return $visits;
        });
    }

    /** By the team of the visit or a manager. */
    public function report(User $actor, SamplingVisit $visit, VisitStatus $status, ?string $reason, ?string $notes, int $version): SamplingVisit
    {
        return $this->change($actor, $visit, 'reportVisit', function (Project $project, SamplingPlan $plan, SamplingVisit $visit) use ($status, $reason, $notes, $version) {
            $visit->requireVersion($version);
            $status->needsReason() && ($reason ?? '') === '' && throw ValidationException::withMessages(['reason' => ['Say why the visit was '.strtolower($status->label()).'.']]);
            $old = $visit->status;
            $visit->fill(['status' => $status, 'status_reason' => $status->needsReason() ? $reason : null, ...($notes === null ? [] : ['notes' => $notes])]);
            if ($visit->isDirty()) {
                $visit->save();
                $day = $visit->start_date->toDateString();
                $old === $status
                    ? $this->history->add($plan, 'plan_visit_changed', "Changed the notes of the visit of {$day} ({$plan->name})")
                    : $this->history->add($plan, 'plan_visit_status', "Visit of {$day} ({$plan->name}): ".strtolower($status->label()), ['status' => $old->value], ['status' => $status->value], $visit->status_reason);
            }

            return $visit;
        });
    }

    /**
     * What looks wrong about each visit: outside the time of the project, or somebody has
     * another visit on the same day. One query for all of them.
     *
     * @param  Collection<int, SamplingVisit>  $visits  With plan.project and team.user
     * @return array<int, list<string>>
     */
    public function warnings(Collection $visits, User $reader): array
    {
        $open = $visits->filter(fn (SamplingVisit $visit) => in_array($visit->status, VisitStatus::open(), true));
        if ($open->isEmpty()) {
            return [];
        }
        $people = $open->flatMap(fn (SamplingVisit $visit) => $visit->team->pluck('user_id'))->unique();
        $others = $people->isEmpty() ? collect() : SamplingVisit::query()->whereIn('status', VisitStatus::open())
            ->whereDate('start_date', '<=', $open->max('end_date'))->whereDate('end_date', '>=', $open->min('start_date'))
            ->whereHas('plan', fn ($q) => $q->whereIn('status', [SamplingPlanStatus::Draft, SamplingPlanStatus::Approved, SamplingPlanStatus::Superseded]))
            ->whereHas('team', fn ($q) => $q->whereIn('user_id', $people))->with('team')->get();
        // The name of a plan the reader cannot open is not told.
        $names = $others->isEmpty() ? collect() : SamplingPlan::query()->visibleTo($reader)->whereKey($others->pluck('sampling_plan_id')->unique())->pluck('name', 'id');

        $warnings = [];
        foreach ($open as $visit) {
            $project = $visit->plan->project;
            $found = array_filter([
                $project->start_date !== null && $visit->start_date->lt($project->start_date) ? "Before the project starts on {$project->start_date->toDateString()}." : null,
                $project->end_date !== null && $visit->end_date->gt($project->end_date) ? "After the project ends on {$project->end_date->toDateString()}." : null,
            ]);
            foreach ($visit->team as $member) {
                $same = $others->first(fn (SamplingVisit $other) => $other->id !== $visit->id && $other->start_date->lte($visit->end_date) && $other->end_date->gte($visit->start_date) && $other->team->contains('user_id', $member->user_id));
                $same === null || $found[] = "{$member->user->name} has another visit on the same day".(isset($names[$same->sampling_plan_id]) ? " ({$names[$same->sampling_plan_id]})" : '').'.';
            }
            $found === [] || $warnings[$visit->id] = array_values($found);
        }

        return $warnings;
    }

    /** @param  \Closure(Project, SamplingPlan, SamplingVisit): mixed  $change */
    private function change(User $actor, SamplingVisit $visit, string $ability, \Closure $change): mixed
    {
        return ProjectTransaction::run($actor, $visit->plan->project, $ability, function (Project $project, SamplingVisit $visit) use ($change) {
            $visit->requireUnlocked();
            $plan = $visit->plan;
            $plan->status !== SamplingPlanStatus::Archived || throw ApiException::conflict('This plan is archived. Restore it before you change its visits.');

            return $change($project, $plan, $visit);
        }, $visit);
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function fields(Project $project, SamplingPlan $plan, array $values): array
    {
        $ids = $values['point_ids'] ?? null;
        if ($ids !== null) {
            $ids = array_values(array_unique($ids));
            $plan->points()->whereKey($ids)->whereIn('status', PlanPointStatus::used())->count() === count($ids) || throw ValidationException::withMessages(['point_ids' => ['Choose points of this plan that are not rejected.']]);
        }
        $members = array_unique($values['members'] ?? []);
        $project->members()->whereKey($members)->count() === count($members) || throw ValidationException::withMessages(['members' => ['Choose people of this project.']]);
        ($values['leader_id'] ?? null) === null || in_array($values['leader_id'], $members, true) || throw ValidationException::withMessages(['leader_id' => ['The leader must be in the team.']]);

        return ['point_ids' => $ids === [] ? null : $ids, 'equipment' => ($values['equipment'] ?? []) ?: null, 'notes' => $values['notes'] ?? null];
    }

    /** @param  list<int>  $members */
    private function saveTeam(SamplingVisit $visit, array $members, ?int $leader): void
    {
        $visit->team()->get()->each->delete();
        foreach (array_unique($members) as $id) {
            $visit->team()->save(new SamplingVisitMember(['user_id' => $id, 'is_leader' => $id === $leader]));
        }
        $visit->unsetRelation('team');
    }

    /** @param  array<string, mixed>  $values */
    private function saveSeasons(SamplingPlan $plan, array $values): void
    {
        $seasons = $values['seasons'] ?? $plan->seasons ?? [];
        ($values['every'] ?? 'once') === 'seasonal' && $seasons === [] && throw ValidationException::withMessages(['seasons' => ['Enter at least one season.']]);
        if (isset($values['seasons']) && $values['seasons'] != $plan->seasons) {
            $plan->seasons = $values['seasons'];
            $plan->save();
        }
    }

    private function days(string $start, string $end): int
    {
        return (int) CarbonImmutable::parse($start, 'UTC')->diffInDays(CarbonImmutable::parse($end, 'UTC'));
    }

    private function plus(string $date, int $days): string
    {
        return CarbonImmutable::parse($date, 'UTC')->addDays($days)->toDateString();
    }
}
