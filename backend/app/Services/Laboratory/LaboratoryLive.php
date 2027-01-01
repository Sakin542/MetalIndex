<?php

namespace App\Services\Laboratory;

use App\Jobs\BroadcastLaboratoryChanges;
use App\Services\Live\SavedChanges;
use App\Support\Tenancy\TenantContext;

/**
 * Tells open pages what changed in a laboratory, after the commit.
 *
 * kind => what the ID is: laboratory, member, authorization, instrument (also its logbook),
 * method, accreditation, report; method and accreditation with the laboratory 0 are the
 * catalogue and the accreditation bodies. The version only goes up within a kind and ID.
 */
class LaboratoryLive extends SavedChanges
{
    public function note(?int $laboratory, string $kind, ?int $id, string $type, ?int $version = null): void
    {
        $this->add(['organization' => TenantContext::current()->requireId(self::class), 'laboratory' => $laboratory, 'kind' => $kind, 'id' => $id, 'type' => $type, 'version' => $version ?? (int) (microtime(true) * 1000)]);
    }

    protected function send(array $changes): void
    {
        foreach (collect($changes)->groupBy(fn (array $c) => "{$c['laboratory']}|{$c['kind']}|{$c['id']}") as $rows) {
            $last = $rows->last();
            // A failure here must not turn a saved change into an error for the person who made it.
            rescue(fn () => TenantContext::current()->run($last['organization'], fn () => BroadcastLaboratoryChanges::dispatch($last['laboratory'], $last['kind'], $last['id'], $last['type'], $rows->max('version'))));
        }
    }
}
