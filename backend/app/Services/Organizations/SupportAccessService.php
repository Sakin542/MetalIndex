<?php

namespace App\Services\Organizations;

use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\SupportAccess;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\AcrossOrganizations;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Visits of platform administrators. Without one, an administrator cannot see anything
 * inside an organization. What a visit allows is decided in OrganizationAccess (reading)
 * and in the middleware `tenant` (nothing else).
 */
class SupportAccessService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function start(User $actor, Organization $organization, string $reason): SupportAccess
    {
        $this->endCurrent($actor);

        return OrganizationTransaction::authorized('visit', $actor, $organization, function (Organization $organization, User $actor, OrganizationAccess $access) use ($reason) {
            if ($access->membership !== null) {
                throw ApiException::conflict('You are a member of this organization. Open it from your own organizations.');
            }

            $visit = SupportAccess::query()->create([
                'user_id' => $actor->getKey(),
                'reason' => $reason,
                'started_at' => now(),
                'expires_at' => now()->addMinutes(config('metalindex.organizations.support_minutes')),
            ]);
            $this->activity->log(
                'organizations', 'support_access_started', "{$actor->name} (platform administrator) started a support visit",
                $visit, null, ['expires_at' => $visit->expires_at->toIso8601String()], $reason, $actor, $organization,
            );

            return $visit->setRelation('organization', $organization);
        });
    }

    public function endCurrent(User $actor): void
    {
        $visit = AcrossOrganizations::supportVisitOf($actor);

        if ($visit !== null) {
            $this->end($visit, now(), "{$actor->name} (platform administrator) ended the support visit", $actor);
        }
    }

    /** For the scheduler: visits whose time is over. */
    public function endOverdue(): int
    {
        return AcrossOrganizations::overdueSupportVisits()
            ->each(fn (SupportAccess $visit) => $this->end($visit, $visit->expires_at, "The support visit of {$visit->user->name} ended after its time was over", null))
            ->count();
    }

    private function end(SupportAccess $visit, Carbon $at, string $description, ?User $actor): void
    {
        TenantContext::current()->run($visit->organization, function () use ($visit, $at, $description, $actor) {
            // Only one of two simultaneous requests ends it and writes the log.
            if (SupportAccess::query()->whereKey($visit->getKey())->whereNull('ended_at')->update(['ended_at' => $at]) === 0) {
                return;
            }

            $actor === null
                ? $this->activity->system('organizations', 'support_access_ended', $description, $visit)
                : $this->activity->log('organizations', 'support_access_ended', $description, $visit, actor: $actor);
        });
    }
}
