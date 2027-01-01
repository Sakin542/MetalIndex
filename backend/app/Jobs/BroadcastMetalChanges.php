<?php

namespace App\Jobs;

use App\Events\MetalsChanged;
use App\Models\Project;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about metals, see MetalLive. */
class BroadcastMetalChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** @param  ?int  $organizationId  NULL: about a standard metal, for everybody who is signed in */
    public function __construct(public readonly ?int $organizationId, public readonly string $kind, public readonly ?int $id, public readonly string $type, public readonly ?int $version)
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live): void
    {
        $live->sendAboutMetals(
            $this->organizationId,
            fn (User $user) => $this->kind !== 'targets' || Project::query()->visibleTo($user)->whereKey($this->id)->exists(),
            fn (array $channels) => new MetalsChanged($channels, $this->kind, $this->id, $this->type, $this->version),
        );
    }
}
