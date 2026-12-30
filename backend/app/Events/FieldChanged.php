<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells open pages to load the field work of a visit again. No coordinates, notes, names,
 * photos or signatures: those are asked for from the API, which checks the access.
 * It is sent from a queued job (BroadcastFieldChanges), so "now" means there.
 */
class FieldChanged implements ShouldBroadcastNow
{
    /** @param  list<string>  $channels  @param  string  $type  See FieldLive */
    public function __construct(private readonly array $channels, public readonly ?int $id, public readonly string $type, public readonly int $version) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'field.changed';
    }

    /** @return array{id: int|null, type: string, version: int} */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'type' => $this->type, 'version' => $this->version];
    }
}
