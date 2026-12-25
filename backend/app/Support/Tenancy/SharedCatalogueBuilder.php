<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/**
 * For Tenancy::Shared: an organization reads shared records with its own, but a bulk
 * change must never reach the shared ones. Changes of single models are checked in
 * BelongsToOrganization.
 */
final class SharedCatalogueBuilder extends Builder
{
    public function update(array $values): int
    {
        return $this->ownOnly(fn () => parent::update($values));
    }

    public function delete(): mixed
    {
        return $this->ownOnly(fn () => parent::delete());
    }

    private function ownOnly(\Closure $change): mixed
    {
        if (TenantContext::current()->id() !== null) {
            $this->whereNotNull($this->qualifyColumn('organization_id'));
        }

        return $change();
    }
}
