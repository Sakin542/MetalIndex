<?php

namespace App\Jobs;

use App\Events\SamplesChanged;
use App\Models\Project;
use App\Models\Sample;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about what was saved together: about the sample, or about several. */
class BroadcastSampleChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $projectId, public readonly ?int $sampleId, public readonly string $type, public readonly ?int $version)
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live): void
    {
        $live->send(
            $this->projectId, 'samples.view',
            fn (User $user) => $this->sampleId === null
                ? Project::query()->visibleTo($user)->whereKey($this->projectId)->exists()
                : Sample::query()->withTrashed()->visibleTo($user)->whereKey($this->sampleId)->exists(),
            fn (array $channels) => new SamplesChanged($channels, $this->sampleId, $this->type, $this->version),
        );
    }
}
