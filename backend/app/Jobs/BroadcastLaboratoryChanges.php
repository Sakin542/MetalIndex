<?php

namespace App\Jobs;

use App\Events\LaboratoryChanged;
use App\Models\LaboratoryReport;
use App\Models\User;
use App\Services\Laboratory\LaboratoryAccess;
use App\Services\Live\LiveChannels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One message about a laboratory, see LaboratoryLive. */
class BroadcastLaboratoryChanges implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** What only people inside a laboratory can read. */
    private const INSIDE = ['authorization'];

    public function __construct(public readonly ?int $laboratoryId, public readonly string $kind, public readonly ?int $id, public readonly string $type, public readonly int $version)
    {
        $this->onQueue('live');
    }

    public function handle(LiveChannels $live): void
    {
        $live->sendAboutLaboratories($this->maySee(...), fn (array $channels) => new LaboratoryChanged($channels, $this->kind, $this->id, $this->laboratoryId, $this->type, $this->version));
    }

    private function maySee(User $user): bool
    {
        $access = LaboratoryAccess::for($user);

        return match (true) {
            $this->kind === 'report' => LaboratoryReport::query()->visibleTo($user)->whereKey($this->id)->exists(),
            $this->laboratoryId === null => $access->reads(),
            in_array($this->kind, self::INSIDE, true) => $access->inside($this->laboratoryId),
            default => $access->sees($this->laboratoryId),
        };
    }
}
