<?php

namespace App\Services\Spatial;

use App\Events\SpatialAnalysisChanged;
use App\Models\Project;
use App\Models\SpatialAnalysis;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;

/**
 * Who gets live messages. Every person has a channel of their own in each project, and
 * whether they may still see the analysis is asked before each message. So somebody who
 * was removed gets nothing more, although their connection is still open.
 */
class LiveChannels
{
    public static function prefix(int $projectId): string
    {
        return 'spatial.'.TenantContext::current()->requireId(self::class).".{$projectId}.";
    }

    /** Answers the WebSocket server that this person may listen; NULL when they may not. @return array<string, mixed>|null */
    public function authorize(User $user, string $channel, string $socket): ?array
    {
        if (preg_match('/^private-spatial\.(\d+)\.(\d+)\.(\d+)$/D', $channel, $part) !== 1 || (int) $part[1] !== TenantContext::current()->id() || (int) $part[3] !== $user->getKey()) {
            return null;
        }
        $access = ProjectAccess::for($user);
        $project = Project::query()->visibleTo($user)->find((int) $part[2]);
        $server = Broadcast::connection();

        return $project !== null && ($access->organization->support !== null || $access->may('gis.view')) && $server instanceof PusherBroadcaster
            ? json_decode($server->getPusher()->authorizeChannel($channel, $socket), true)
            : null;
    }

    /** After every change of the status. An unreachable server never stops the work: the pages also ask by themselves. */
    public function tell(int $analysisId): void
    {
        rescue(function () use ($analysisId) {
            $analysis = SpatialAnalysis::query()->with('currentVersion:id,organization_id,spatial_analysis_id,number')->find($analysisId);
            if ($analysis === null) {
                return;
            }
            $prefix = self::prefix($analysis->project_id);
            $channels = array_map(fn (int $id) => $prefix.$id, array_values(array_filter($this->listening($prefix), fn (int $id) => $this->maySee($id, $analysis))));
            foreach (array_chunk($channels, 100) as $some) {
                event(new SpatialAnalysisChanged($some, $analysis->id, $analysis->currentVersion?->number, $analysis->status, $analysis->is_outdated));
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

    private function maySee(int $userId, SpatialAnalysis $analysis): bool
    {
        $user = User::query()->find($userId);
        if ($user === null || ! $user->isActive()) {
            return false;
        }
        $access = ProjectAccess::for($user);

        return ($access->organization->support !== null || $access->may('gis.view')) && SpatialAnalysis::query()->visibleTo($user)->whereKey($analysis->id)->exists();
    }
}
