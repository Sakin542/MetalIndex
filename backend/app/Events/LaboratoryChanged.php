<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tells open pages to load something of a laboratory again. Only what to load: no names,
 * notes, file names or certificate numbers, those are asked for from the API, which checks
 * the access. Sent from BroadcastLaboratoryChanges.
 */
class LaboratoryChanged implements ShouldBroadcastNow
{
    /** @param  list<string>  $channels  @param  string  $kind  see LaboratoryLive */
    public function __construct(private readonly array $channels, public readonly string $kind, public readonly ?int $id, public readonly ?int $laboratoryId, public readonly string $type, public readonly int $version) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $name) => new PrivateChannel($name), $this->channels);
    }

    public function broadcastAs(): string
    {
        return 'laboratory.changed';
    }

    /** @return array{kind: string, id: int|null, laboratory_id: int|null, type: string, version: int} */
    public function broadcastWith(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id, 'laboratory_id' => $this->laboratoryId, 'type' => $this->type, 'version' => $this->version];
    }
}
