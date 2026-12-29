<?php

namespace App\Jobs;

use App\Events\TrackingChanged;
use App\Models\Project;
use App\Models\Sample;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about what was saved together, see TrackingLive. */
class BroadcastTrackingChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** @param  list<int>|null  $people */
    public function __construct(public readonly int $projectId, public readonly string $type, public readonly ?int $id, public readonly int $version, public readonly ?array $people = null)
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live): void
    {
        $ofSample = $this->id !== null && in_array($this->type, ['custody', 'code'], true);
        $live->send(
            $this->projectId, 'samples.view',
            fn (User $user) => ($this->people === null || in_array($user->id, $this->people, true)) && ($ofSample
                ? Sample::query()->withTrashed()->visibleTo($user)->whereKey($this->id)->exists()
                : Project::query()->visibleTo($user)->whereKey($this->projectId)->exists()),
            fn (array $channels) => new TrackingChanged($channels, $this->id, $this->type, $this->version),
        );
    }
}
