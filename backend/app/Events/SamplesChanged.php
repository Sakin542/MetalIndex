<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells open pages to load samples again. No names, notes or coordinates: those are asked
 * for from the API, which checks the access. Without an ID several samples changed at once.
 * It is sent from a queued job (BroadcastSampleChanges), so "now" means there.
 */
class SamplesChanged implements ShouldBroadcastNow
{
    /** @param  list<string>  $channels  @param  string  $type  created, updated, status, deleted or bulk */
    public function __construct(private readonly array $channels, public readonly ?int $id, public readonly string $type, public readonly ?int $version) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'samples.changed';
    }

    /** @return array{id: int|null, type: string, version: int|null} */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'type' => $this->type, 'version' => $this->version];
    }
}
