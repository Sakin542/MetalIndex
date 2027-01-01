<?php

namespace App\Services\Tracking;

use App\Jobs\BroadcastTrackingChanges;
use App\Services\Live\SavedChanges;
use App\Support\Tenancy\TenantContext;

/**
 * Tells open pages about custody, codes, labels and check lists.
 *
 * type => what the ID is: custody and code => sample, label => label PDF, list => check list,
 * transfer => transfer, storage => storage place, disposal and problem => its own row, export => file,
 * notice => nothing, somebody got a notification. The version only goes up within a type and ID.
 */
class TrackingLive extends SavedChanges
{
    /**
     * @param  ?int  $projectId  NULL: a storage place, which is for samples of several projects
     * @param  list<int>|null  $people  Only for them
     * @param  list<int>  $samples  Whoever sees one of these may hear it too, e.g. a laboratory. They are not sent.
     */
    public function note(?int $projectId, string $type, ?int $id, int $version, ?array $people = null, array $samples = []): void
    {
        $this->add(['organization' => TenantContext::current()->requireId(self::class), 'project' => $projectId, 'type' => $type, 'id' => $id, 'version' => $version, 'people' => $people, 'samples' => $samples]);
    }

    /** A version for what has no number of its own. The project is locked, so it only goes up. */
    public static function now(): int
    {
        return (int) (microtime(true) * 1000);
    }

    protected function send(array $changes): void
    {
        foreach (collect($changes)->groupBy(fn (array $c) => $c['project'].($c['people'] === null ? '' : ' people')) as $rows) {
            $first = $rows->first();
            $one = fn (string $key) => $rows->pluck($key)->unique()->count() === 1 ? $first[$key] : null;
            $type = $one('type');
            $people = $first['people'] === null ? null : $rows->pluck('people')->flatten()->unique()->values()->all();
            rescue(fn () => TenantContext::current()->run($first['organization'], fn () => BroadcastTrackingChanges::dispatch(
                $first['project'], $type ?? 'bulk', $type === null ? null : $one('id'), $rows->max('version'), $people, $rows->pluck('samples')->flatten()->unique()->values()->all(),
            )));
        }
    }
}
