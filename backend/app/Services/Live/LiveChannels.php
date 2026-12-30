<?php

namespace App\Services\Live;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;

/**
 * Who gets live messages, for every part of the application. Each person has a channel of
 * their own in each project, and whether they may still see the record is asked before each
 * message. So somebody who was removed gets nothing more, although their connection is open.
 *
 * A new kind of message needs an event with its own broadcastAs() and a call of send(); the
 * browser listens with useLive().
 */
class LiveChannels
{
    /** Any of these lets a person listen in a project. What they get is decided for each message. */
    private const PERMISSIONS = ['gis.view', 'samples.view', 'sampling_plans.view'];

    public static function prefix(int $projectId): string
    {
        return 'project.'.TenantContext::current()->requireId(self::class).".{$projectId}.";
    }

    /** Answers the WebSocket server that this person may listen; NULL when they may not. @return array<string, mixed>|null */
    public function authorize(User $user, string $channel, string $socket): ?array
    {
        if (preg_match('/^private-project\.(\d+)\.(\d+)\.(\d+)$/D', $channel, $part) !== 1 || (int) $part[1] !== TenantContext::current()->id() || (int) $part[3] !== $user->getKey()) {
            return null;
        }
        $access = ProjectAccess::for($user);
        $project = Project::query()->visibleTo($user)->find((int) $part[2]);
        $server = Broadcast::connection();

        return $project !== null && $server instanceof PusherBroadcaster && array_filter(self::PERMISSIONS, fn (string $p) => self::may($access, $p)) !== []
            ? json_decode($server->getPusher()->authorizeChannel($channel, $socket), true)
            : null;
    }

    /**
     * An unreachable server never stops the work: the pages also ask by themselves.
     *
     * @param  Closure(User): bool  $maySee
     * @param  Closure(list<string>): object  $event  The event for these channels
     */
    public function send(int $projectId, string $permission, Closure $maySee, Closure $event): void
    {
        rescue(function () use ($projectId, $permission, $maySee, $event) {
            $prefix = self::prefix($projectId);
            $channels = [];
            foreach ($this->listening($prefix) as $id) {
                $user = User::query()->find($id);
                if ($user !== null && $user->isActive() && self::may(ProjectAccess::for($user), $permission) && $maySee($user)) {
                    $channels[] = $prefix.$id;
                }
            }
            foreach (array_chunk($channels, 100) as $some) {
                event($event($some));
            }
        });
    }

    /** IDs of the people with an open page, from the WebSocket server. @return list<int> */
    protected function listening(string $prefix): array
    {
        $server = Broadcast::connection();
        if (! $server instanceof PusherBroadcaster) {
            return [];
        }
        $open = (array) $server->getPusher()->getChannels(['filter_by_prefix' => "private-{$prefix}"])->channels;

        return array_map(fn (string $name) => (int) substr($name, strrpos($name, '.') + 1), array_map(strval(...), array_keys($open)));
    }

    private static function may(ProjectAccess $access, string $permission): bool
    {
        return $access->organization->support !== null || $access->may($permission);
    }
}
