<?php

namespace App\Services\Live;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;

/**
 * Who gets live messages, for every part of the application. Each person has a channel of
 * their own in each project, and one for the custody of containers, because people of a
 * laboratory are not in the projects they get samples from. On both, whether they may still see the record is asked before each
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

    private static function custodyPrefix(): string
    {
        return 'custody.'.TenantContext::current()->requireId(self::class).'.';
    }

    /**
     * Answers the WebSocket server that this person may listen; NULL when they may not.
     * Metals: everybody in the organization, and with organization 0 whoever is signed in. @return array<string, mixed>|null
     */
    public function authorize(User $user, string $channel, string $socket): ?array
    {
        if (preg_match('/^private-metals\.(\d+)\.(\d+)$/D', $channel, $part) === 1) {
            return (int) $part[1] === (TenantContext::current()->id() ?? 0) && (int) $part[2] === $user->getKey() ? $this->sign($channel, $socket) : null;
        }
        if (preg_match('/^private-laboratory\.(\d+)\.(\d+)$/D', $channel, $part) === 1) {
            return (int) $part[1] === TenantContext::current()->id() && (int) $part[2] === $user->getKey() && self::may(ProjectAccess::for($user), 'laboratories.view') ? $this->sign($channel, $socket) : null;
        }
        if (preg_match('/^private-(?:custody\.(\d+)|project\.(\d+)\.(\d+))\.(\d+)$/D', $channel, $part) !== 1 || (int) ($part[1] ?: $part[2]) !== TenantContext::current()->id() || (int) $part[4] !== $user->getKey()) {
            return null;
        }
        $access = ProjectAccess::for($user);
        $mayListen = $part[1] !== '' ? self::may($access, 'samples.view')
            : Project::query()->visibleTo($user)->whereKey((int) $part[3])->exists() && array_filter(self::PERMISSIONS, fn (string $p) => self::may($access, $p)) !== [];

        return $mayListen ? $this->sign($channel, $socket) : null;
    }

    /** @return array<string, mixed>|null */
    private function sign(string $channel, string $socket): ?array
    {
        $server = Broadcast::connection();

        return $server instanceof PusherBroadcaster ? json_decode($server->getPusher()->authorizeChannel($channel, $socket), true) : null;
    }

    /**
     * About metals. A standard metal (NULL) concerns everybody who is signed in, in whatever
     * organization they work; one of an organization only the people who are in it right now.
     *
     * @param  Closure(User): bool  $maySee
     * @param  Closure(list<string>): object  $event
     */
    public function sendAboutMetals(?int $organizationId, Closure $maySee, Closure $event): void
    {
        rescue(function () use ($organizationId, $maySee, $event) {
            $channels = [];
            foreach ($this->open('metals.'.($organizationId === null ? '' : "{$organizationId}.")) as $name) {
                [, $at, $id] = explode('.', $name);
                $user = User::query()->find((int) $id);
                if ($user === null || ! $user->isActive()) {
                    continue;
                }
                $organization = (int) $at === 0 ? null : Organization::query()->find((int) $at);
                $may = (int) $at === 0 ? $user->hasVerifiedEmail() : $organization !== null && OrganizationAccess::for($user, $organization)->isInside()
                    && OrganizationAccess::for($user, $organization)->mayEnter() && TenantContext::current()->run($organization, fn () => $maySee($user));
                $may && $channels[] = $name;
            }
            foreach (array_chunk($channels, 100) as $some) {
                event($event($some));
            }
        });
    }

    /**
     * About a laboratory, to people of the organization with an open page. Each one is asked
     * again, so somebody who left the laboratory hears nothing more.
     *
     * @param  Closure(User): bool  $maySee
     * @param  Closure(list<string>): object  $event
     */
    public function sendAboutLaboratories(Closure $maySee, Closure $event): void
    {
        rescue(function () use ($maySee, $event) {
            $prefix = 'laboratory.'.TenantContext::current()->requireId(self::class).'.';
            $people = User::query()->whereKey($this->listening($prefix))->get()->filter(fn (User $user) => $user->isActive() && self::may(ProjectAccess::for($user), 'laboratories.view') && $maySee($user));
            foreach ($people->map(fn (User $user) => $prefix.$user->getKey())->chunk(100) as $some) {
                event($event($some->values()->all()));
            }
        });
    }

    /**
     * An unreachable server never stops the work: the pages also ask by themselves.
     *
     * @param  ?int  $projectId  NULL: only on the custody channels
     * @param  Closure(User): bool  $maySee
     * @param  Closure(list<string>): object  $event  The event for these channels
     * @param  bool  $custody  Also on the custody channels
     */
    public function send(?int $projectId, string $permission, Closure $maySee, Closure $event, bool $custody = false): void
    {
        rescue(function () use ($projectId, $permission, $maySee, $event, $custody) {
            $channels = $may = [];
            foreach ([...($projectId === null ? [] : [self::prefix($projectId)]), ...($custody ? [self::custodyPrefix()] : [])] as $prefix) {
                foreach ($this->listening($prefix) as $id) {
                    $user = isset($may[$id]) ? null : User::query()->find($id);
                    $may[$id] ??= $user !== null && $user->isActive() && self::may(ProjectAccess::for($user), $permission) && $maySee($user);
                    $may[$id] && $channels[] = $prefix.$id;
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
        return array_map(fn (string $name) => (int) substr($name, strrpos($name, '.') + 1), $this->open($prefix));
    }

    /** Names of the channels with an open page, without "private-". @return list<string> */
    protected function open(string $prefix): array
    {
        $server = Broadcast::connection();
        if (! $server instanceof PusherBroadcaster) {
            return [];
        }
        $open = (array) $server->getPusher()->getChannels(['filter_by_prefix' => "private-{$prefix}"])->channels;

        return array_map(fn (string $name) => substr($name, strlen('private-')), array_map(strval(...), array_keys($open)));
    }

    /** The platform role says nothing about somebody who is not, or no longer, in this organization. */
    private static function may(ProjectAccess $access, string $permission): bool
    {
        return $access->organization->mayEnter() && ($access->organization->support !== null || $access->may($permission));
    }
}
