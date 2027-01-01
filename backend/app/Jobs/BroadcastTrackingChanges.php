<?php

namespace App\Jobs;

use App\Events\TrackingChanged;
use App\Models\CheckList;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\StoragePlace;
use App\Models\User;
use App\Services\Live\LiveChannels;
use App\Support\Projects\ProjectAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about what was saved together, see TrackingLive. */
class BroadcastTrackingChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** @param  list<int>|null  $people  @param  list<int>  $samples */
    public function __construct(public readonly ?int $projectId, public readonly string $type, public readonly ?int $id, public readonly int $version, public readonly ?array $people = null, public readonly array $samples = [])
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live): void
    {
        $live->send($this->projectId, 'samples.view', $this->maySee(...), fn (array $channels) => new TrackingChanged($channels, $this->id, $this->type, $this->version), custody: true);
    }

    private function maySee(User $user): bool
    {
        if ($this->people !== null) {
            return in_array($user->id, $this->people, true);
        }

        return match ($this->id === null ? null : $this->type) {
            'custody', 'code' => Sample::query()->withTrashed()->visibleTo($user)->whereKey($this->id)->exists(),
            'transfer' => SampleTransfer::query()->visibleTo($user)->whereKey($this->id)->exists(),
            'list' => CheckList::query()->visibleTo($user)->whereKey($this->id)->exists(),
            'laboratory' => ProjectAccess::for($user)->may('laboratories.view'),
            'storage' => StoragePlace::query()->visibleTo($user)->whereKey($this->id)->exists(),
            default => ($this->projectId !== null && Project::query()->visibleTo($user)->whereKey($this->projectId)->exists())
                || ($this->samples !== [] && Sample::query()->withTrashed()->visibleTo($user)->whereKey($this->samples)->exists()),
        };
    }
}
