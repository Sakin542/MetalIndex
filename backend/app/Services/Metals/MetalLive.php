<?php

namespace App\Services\Metals;

use App\Jobs\BroadcastMetalChanges;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Services\Live\SavedChanges;
use App\Support\Tenancy\TenantContext;

/** Notices what changed about metals and tells open pages after the commit: one message for each kind of thing saved together. */
class MetalLive extends SavedChanges
{
    /** The metal itself. A standard one concerns everybody, one of an organization only that. */
    public function metal(HeavyMetal $metal, string $type): void
    {
        $this->note($metal->organization_id, 'metal', $metal->id, $type, $metal->version);
    }

    /** Favourites, order and units: settings. Saved lists: group. */
    public function ofOrganization(string $kind, ?int $id, string $type, ?int $version): void
    {
        $this->note(TenantContext::current()->requireId(self::class), $kind, $id, $type, $version);
    }

    /** The target metals of a project; only people who see the project are told. */
    public function targets(Project $project): void
    {
        $this->note($project->organization_id, 'targets', $project->id, 'updated', $project->version);
    }

    /** Counts, limits or holding-time rules of a metal changed; NULL: of several. */
    public function usage(?int $organizationId, ?int $metalId, string $type): void
    {
        $this->note($organizationId, 'usage', $metalId, $type, null);
    }

    private function note(?int $organization, string $kind, ?int $id, string $type, ?int $version): void
    {
        $this->add(['organization' => $organization, 'kind' => $kind, 'id' => $id, 'type' => $type, 'version' => $version]);
    }

    protected function send(array $changes): void
    {
        foreach (collect($changes)->groupBy(fn (array $c) => "{$c['organization']}|{$c['kind']}".($c['kind'] === 'targets' ? "|{$c['id']}" : '')) as $rows) {
            $last = $rows->last();
            $one = $rows->pluck('id')->unique()->count() === 1;
            $send = fn () => BroadcastMetalChanges::dispatch($last['organization'], $last['kind'], $one ? $last['id'] : null, $rows->pluck('type')->unique()->count() === 1 ? $last['type'] : 'bulk', $one ? $rows->max('version') : null);
            // A failure here must not turn a saved change into an error for the person who made it.
            rescue(fn () => $last['organization'] === null ? TenantContext::current()->platform($send) : TenantContext::current()->run($last['organization'], $send));
        }
    }
}
