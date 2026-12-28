<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Tells open pages to load an analysis again. No names, values or coordinates: those are asked for from the API, which checks the access. */
class SpatialAnalysisChanged implements ShouldBroadcastNow
{
    /** @param  list<string>  $channels */
    public function __construct(private readonly array $channels, public readonly int $id, public readonly ?int $version, public readonly string $status, public readonly bool $outdated) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'spatial.changed';
    }

    /** @return array{id: int, version: int|null, status: string, outdated: bool} */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'version' => $this->version, 'status' => $this->status, 'outdated' => $this->outdated];
    }
}
