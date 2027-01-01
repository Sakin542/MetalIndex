<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells open pages to load metals again. Only what to load: no names or values, those are
 * asked for from the API, which checks the access. Sent from BroadcastMetalChanges.
 */
class MetalsChanged implements ShouldBroadcastNow
{
    /** @param  list<string>  $channels  @param  string  $kind  metal, settings, group, targets (the ID is that of the project) or usage */
    public function __construct(private readonly array $channels, public readonly string $kind, public readonly ?int $id, public readonly string $type, public readonly ?int $version) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'metals.changed';
    }

    /** @return array{kind: string, id: int|null, type: string, version: int|null} */
    public function broadcastWith(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id, 'type' => $this->type, 'version' => $this->version];
    }
}
