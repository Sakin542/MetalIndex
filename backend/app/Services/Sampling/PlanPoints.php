<?php

namespace App\Services\Sampling;

use App\Enums\CoordinateSource;
use App\Enums\PlanPointStatus;
use App\Enums\PointOrigin;
use App\Enums\SamplingPlanStatus;
use App\Enums\SitePurpose;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Sites\SiteService;
use App\Support\Sampling\Generator;
use App\Support\Sites\Coordinate;
use Illuminate\Validation\ValidationException;

/** Decisions about the points of a draft, points added by hand, and the sites made from an approved plan. */
class PlanPoints
{
    /** In one request; asking again continues where it stopped. */
    public const SITES_AT_ONCE = 250;

    public function __construct(private readonly ProjectHistory $history, private readonly PlanMap $map, private readonly SiteService $sites) {}

    /**
     * Accept, reject, or take the decision back. Points without any decision only, unless they are named.
     *
     * @param  'accept'|'reject'|'reset'  $action
     * @param  list<int>|null  $ids  null: every point without a decision
     */
    public function decide(User $actor, SamplingPlan $plan, string $action, ?array $ids, ?string $reason): int
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($actor, $action, $ids, $reason) {
            $points = $plan->points()->when($ids === null, fn ($q) => $q->where('status', PlanPointStatus::Suggested), fn ($q) => $q->whereKey($ids))->get();
            $ids === null || $points->count() === count(array_unique($ids)) || throw ValidationException::withMessages(['points' => ['Some of these points are not in this plan. Load it again.']]);
            $points->contains('status', PlanPointStatus::Replaced) && throw ApiException::conflict('A replaced point keeps its decision. Change the point that stands for it.');
            if ($action === 'reset') {
                foreach ($points as $point) {
                    // Back to where it was suggested. A site at another place no longer fits.
                    $point->moved() && $point->sampling_site_id = null;
                    $point->fill(['status' => PlanPointStatus::Suggested, 'decision_reason' => null, 'decided_by' => null, 'decided_at' => null, 'latitude' => $point->original_latitude, 'longitude' => $point->original_longitude]);
                    $point->stratum = $this->map->place($plan, (float) $point->latitude, (float) $point->longitude)['stratum'];
                    $point->save();
                }
            } else {
                $values = ['decided_by' => $actor->getKey(), 'decided_at' => now(), 'status' => $action === 'accept' ? PlanPointStatus::Accepted : PlanPointStatus::Rejected];
                // Accepting a moved point keeps why it was moved.
                $action === 'reject' && $values['decision_reason'] = $reason;
                foreach (array_chunk($points->modelKeys(), 500) as $chunk) {
                    $plan->points()->whereKey($chunk)->update($values);
                }
            }
            if ($points->isNotEmpty()) {
                $what = ['accept' => 'Accepted', 'reject' => 'Rejected', 'reset' => 'Took back the decision about'][$action];
                $labels = $points->count() > 10 ? $points->count().' points' : $points->pluck('label')->implode(', ');
                $this->history->add($plan, "plan_points_{$action}", "{$what} {$labels} of {$plan->name}", reason: $reason);
            }

            return $points->count();
        });
    }

    /** @return array{SamplingPlanPoint, list<array{code: string, message: string}>} */
    public function move(User $actor, SamplingPlan $plan, SamplingPlanPoint $point, string $latitude, string $longitude, string $reason): array
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($actor, $point, $latitude, $longitude, $reason) {
            $point = $this->fresh($plan, $point);
            [$old, $suggested] = [$point->only(['latitude', 'longitude']), $this->suggestedStratum($plan, $point)];
            $found = $this->map->place($plan, (float) $latitude, (float) $longitude, $suggested);
            // A site made for the old place does not belong to the new one.
            $point->fill(['latitude' => $latitude, 'longitude' => $longitude, 'stratum' => $found['stratum'], 'sampling_site_id' => null, ...$this->accepted($actor, $reason)])->save();
            $this->history->add($plan, 'plan_point_moved', "Moved {$point->label} of {$plan->name}", $old, $point->only(['latitude', 'longitude']), $reason);

            return [$point, $found['warnings']];
        });
    }

    /** An existing site of the project stands for the point. */
    public function useSite(User $actor, SamplingPlan $plan, SamplingPlanPoint $point, int $siteId): SamplingPlanPoint
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($actor, $point, $siteId) {
            $point = $this->fresh($plan, $point);
            $site = SamplingSite::query()->where('project_id', $plan->project_id)->current()->find($siteId);
            $distance = $site === null ? INF : Coordinate::metres($point->latitude, $point->longitude, $site->latitude, $site->longitude);
            $distance <= PlanMap::NEAR_SITE_M || throw ValidationException::withMessages(['sampling_site_id' => ['Choose a site of this project within '.PlanMap::NEAR_SITE_M.' m of the point.']]);
            $plan->points()->where('sampling_site_id', $siteId)->whereKeyNot($point->id)->exists() && throw ValidationException::withMessages(['sampling_site_id' => ['Another point of this plan already uses this site.']]);
            $reason = "Uses the existing site {$site->site_code}, ".round($distance).' m away';
            $point->fill(['latitude' => $site->latitude, 'longitude' => $site->longitude, 'sampling_site_id' => $site->id, 'stratum' => $this->map->place($plan, (float) $site->latitude, (float) $site->longitude)['stratum'], ...$this->accepted($actor, $reason)])->save();
            $this->history->add($plan, 'plan_point_site_used', "{$point->label} of {$plan->name} uses the site {$site->site_code}", reason: $reason);

            return $point;
        });
    }

    /** Another place instead of this one. The old point stays in the plan, with the reason. @return array{SamplingPlanPoint, list<array{code: string, message: string}>} */
    public function replace(User $actor, SamplingPlan $plan, SamplingPlanPoint $point, string $latitude, string $longitude, string $reason): array
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($actor, $point, $latitude, $longitude, $reason) {
            $point = $this->fresh($plan, $point);
            $found = $this->map->place($plan, (float) $latitude, (float) $longitude, $this->suggestedStratum($plan, $point));
            $new = $this->add($plan, $latitude, $longitude, $found['stratum'], PointOrigin::Replacement, "Instead of {$point->label}: {$reason}", ['replaces_point_id' => $point->id, 'is_background' => $point->is_background, ...$this->accepted($actor)]);
            $point->fill([...$this->accepted($actor, $reason), 'status' => PlanPointStatus::Replaced])->save();
            $this->history->add($plan, 'plan_point_replaced', "Replaced {$point->label} of {$plan->name} by {$new->label}", $point->only(['latitude', 'longitude']), $new->only(['latitude', 'longitude']), $reason);

            return [$new, $found['warnings']];
        });
    }

    /** By hand, in a plan of any method. @return array{SamplingPlanPoint, list<array{code: string, message: string}>} */
    public function addManual(User $actor, SamplingPlan $plan, string $latitude, string $longitude, string $reason, bool $background): array
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($actor, $latitude, $longitude, $reason, $background) {
            $found = $this->map->place($plan, (float) $latitude, (float) $longitude);
            $point = $this->add($plan, $latitude, $longitude, $found['stratum'], PointOrigin::Manual, $reason, ['is_background' => $background, ...$this->accepted($actor)]);
            $this->history->add($plan, 'plan_point_added', "Added {$point->label} to {$plan->name}", null, $point->only(['latitude', 'longitude']), $reason);

            return [$point, $found['warnings']];
        });
    }

    /** One suggestion in each of the largest gaps. @return int How many were added */
    public function suggest(User $actor, SamplingPlan $plan, int $count): int
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($count) {
            $gaps = array_slice($this->map->density($plan)['gaps'], 0, $count);
            $gaps !== [] || throw ApiException::unprocessable('No gap was found. Suggestions need an area and at least one point.');
            foreach ($gaps as $gap) {
                [$latitude, $longitude] = [Coordinate::format($gap['latitude']), Coordinate::format($gap['longitude'])];
                $this->add($plan, $latitude, $longitude, $this->map->place($plan, $gap['latitude'], $gap['longitude'])['stratum'], PointOrigin::Gap, 'In a gap, farthest from any other point: '.self::distance($gap['distance_m']));
            }
            $this->history->add($plan, 'plan_points_suggested', 'Suggested '.count($gaps)." more points in the largest gaps of {$plan->name}");

            return count($gaps);
        });
    }

    public function markBackground(User $actor, SamplingPlan $plan, SamplingPlanPoint $point, bool $background): SamplingPlanPoint
    {
        return $this->change($actor, $plan, function (SamplingPlan $plan) use ($point, $background) {
            $point = $plan->points()->findOrFail($point->id);
            $point->is_background = $background;
            if ($point->isDirty()) {
                $point->save();
                $this->history->add($plan, 'plan_point_background', "{$point->label} of {$plan->name} is ".($background ? 'now a background location' : 'no longer a background location'));
            }

            return $point;
        });
    }

    /**
     * Accepted points without a site become sites with the status Planned. Pressing it twice
     * makes nothing twice: the project is locked, and every point remembers its site.
     *
     * @return array{created: int, left: int}
     */
    public function createSites(User $actor, SamplingPlan $plan, SiteType $type, ?string $description): array
    {
        return ProjectTransaction::run($actor, $plan->project, 'managePlan', function (Project $project, SamplingPlan $plan) use ($actor, $type, $description) {
            $plan->status === SamplingPlanStatus::Approved || throw ApiException::conflict('Approve the plan first. Only the points of an approved plan become sampling sites.');
            $open = $plan->points()->where('status', PlanPointStatus::Accepted)->whereNull('sampling_site_id')->orderBy('id');
            $total = $open->count();
            $points = $open->limit(self::SITES_AT_ONCE)->get();
            foreach ($points as $point) {
                $site = $this->sites->add($actor, $project, [
                    'site_name' => mb_substr($plan->name, 0, 230)." {$point->label}", 'site_type' => $type, 'type_description' => $type === SiteType::Other ? $description : null, 'sampling_environment' => $plan->sample_environment,
                    'site_status' => SiteStatus::Planned, 'purpose' => $point->is_background ? SitePurpose::Background : null, 'latitude' => $point->latitude, 'longitude' => $point->longitude, 'coordinate_source' => CoordinateSource::Map,
                    'description' => "Point {$point->label} of the sampling plan {$plan->name}, version {$plan->version_number}. {$point->reason}.",
                ], [], 'site_registered', "From the plan {$plan->name}, {$point->label}: registered the site", "plan-point:{$point->id}");
                $point->sampling_site_id = $site->id;
                $point->save();
            }
            $points->isEmpty() || $this->history->add($plan, 'plan_sites_created', "Created {$points->count()} sampling sites from {$plan->name}, version {$plan->version_number}");

            return ['created' => $points->count(), 'left' => $total - $points->count()];
        }, $plan);
    }

    public static function distance(float $metres): string
    {
        return $metres < 1000 ? round($metres).' m' : number_format($metres / 1000, 1).' km';
    }

    /** @param  \Closure(SamplingPlan): mixed  $change */
    private function change(User $actor, SamplingPlan $plan, \Closure $change): mixed
    {
        return ProjectTransaction::run($actor, $plan->project, 'update', function (Project $project, SamplingPlan $plan) use ($change) {
            PlanService::requireDraft($plan);

            return $change($plan);
        }, $plan);
    }

    private function fresh(SamplingPlan $plan, SamplingPlanPoint $point): SamplingPlanPoint
    {
        $point = $plan->points()->findOrFail($point->id);
        $point->status !== PlanPointStatus::Replaced || throw ApiException::conflict('This point was already replaced. Change the point that stands for it.');

        return $point;
    }

    private function suggestedStratum(SamplingPlan $plan, SamplingPlanPoint $point): ?string
    {
        return $this->map->place($plan, (float) $point->original_latitude, (float) $point->original_longitude)['stratum'];
    }

    /** @return array<string, mixed> */
    private function accepted(User $actor, ?string $reason = null): array
    {
        return ['status' => PlanPointStatus::Accepted, 'decided_by' => $actor->getKey(), 'decided_at' => now(), 'decision_reason' => $reason];
    }

    /** @param  array<string, mixed>  $values */
    private function add(SamplingPlan $plan, string $latitude, string $longitude, ?string $stratum, PointOrigin $origin, string $reason, array $values = []): SamplingPlanPoint
    {
        $labels = $plan->points()->pluck('label');
        $labels->count() < Generator::MAX_POINTS || throw ApiException::unprocessable('A plan can have '.number_format(Generator::MAX_POINTS).' points at most.');
        $number = 1 + (int) $labels->map(fn (string $label) => (int) substr($label, 1))->max();

        return $plan->points()->create([
            'label' => 'P'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), 'latitude' => $latitude, 'longitude' => $longitude, 'original_latitude' => $latitude, 'original_longitude' => $longitude,
            'stratum' => $stratum, 'origin' => $origin, 'reason' => mb_substr($reason, 0, 500), ...$values,
        ]);
    }
}
