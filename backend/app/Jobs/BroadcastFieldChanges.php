<?php

namespace App\Jobs;

use App\Events\FieldChanged;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Live\LiveChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about what was saved together, see FieldLive. */
class BroadcastFieldChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** @param  list<int>  $visits */
    public function __construct(public readonly int $projectId, public readonly string $type, public readonly array $visits, public readonly int $version)
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live, RecordPolicy $policy): void
    {
        $visits = SamplingVisit::query()->whereKey($this->visits)->get();
        $live->send(
            $this->projectId, 'sampling_plans.view',
            fn (User $user) => $visits->contains(fn (SamplingVisit $visit) => $policy->viewField($user, $visit)->allowed()),
            fn (array $channels) => new FieldChanged($channels, count($this->visits) === 1 ? $this->visits[0] : null, $this->type, $this->version),
        );
    }
}
