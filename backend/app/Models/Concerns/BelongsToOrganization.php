<?php

namespace App\Models\Concerns;

use App\Exceptions\ApiException;
use App\Exceptions\TenancyException;
use App\Models\Organization;
use App\Support\Tenancy\SharedCatalogueBuilder;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * For every model whose table has organization_id. It
 *
 * - limits every query to the current organization (TenantScope),
 * - sets organization_id on create, and never lets it change,
 * - refuses to save or delete a record of another organization,
 * - refuses a parent of another organization or another project (tenantParents()).
 *
 * How to add a table: TENANCY.md in the root of the repository.
 */
trait BelongsToOrganization
{
    /** What an empty organization_id means. Most tables: it cannot be empty. */
    public static function tenancy(): Tenancy
    {
        return Tenancy::Owned;
    }

    /**
     * Foreign keys to other tenant models: column => model class.
     *
     * @return array<string, class-string<Model>|null>
     */
    protected function tenantParents(): array
    {
        return [];
    }

    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new TenantScope);

        static::saving(function (self $model) {
            $model->exists ? $model->guardOrganization() : $model->claimOrganization();
            $model->checkTenantParents();
        });

        static::deleting(fn (self $model) => $model->guardOrganization());
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function newEloquentBuilder($query): Builder
    {
        return static::tenancy() === Tenancy::Shared ? new SharedCatalogueBuilder($query) : parent::newEloquentBuilder($query);
    }

    /** Models in a queued job are loaded without scopes; the organization still applies. */
    public function newQueryForRestoration($ids): Builder
    {
        $query = parent::newQueryForRestoration($ids);
        (new TenantScope)->apply($query, $this);

        return $query;
    }

    private function claimOrganization(): void
    {
        $current = $this->currentOrganization();
        $given = $this->getAttributes()['organization_id'] ?? null;

        if ($given !== null && (int) $given !== $current) {
            throw new TenancyException('A new '.class_basename($this).' can only belong to the current organization.');
        }

        $this->setAttribute('organization_id', $current);
    }

    private function guardOrganization(): void
    {
        if ($this->isDirty('organization_id')) {
            throw new TenancyException('A record cannot move to another organization.');
        }
        if (! array_key_exists('organization_id', $this->getAttributes())) {
            throw new TenancyException('Load '.class_basename($this).' with organization_id before you change it.');
        }

        $current = $this->currentOrganization();
        $own = $this->getAttributes()['organization_id'];

        match (true) {
            $own === null && static::tenancy() === Tenancy::Personal, $own !== null && (int) $own === $current, $own === $current => null,
            $own === null && static::tenancy() === Tenancy::Shared => throw ApiException::forbidden('This record is shared with every organization and can only be read.'),
            default => throw (new ModelNotFoundException)->setModel(static::class, [$this->getKey()]),
        };
    }

    private function currentOrganization(): ?int
    {
        $context = TenantContext::current();

        if ($context->seesEverything()) {
            throw new TenancyException('Nothing can be changed while reading across organizations.');
        }

        return static::tenancy() === Tenancy::Owned ? $context->requireId(static::class) : $context->id();
    }

    /** Foreign or missing: the same message, so IDs cannot be probed. */
    private function checkTenantParents(): void
    {
        $parents = array_filter($this->tenantParents(), fn (string $column) => ($this->getAttributes()[$column] ?? null) !== null, ARRAY_FILTER_USE_KEY);

        if ($parents === [] || ($this->exists && ! $this->isDirty(array_keys($parents)))) {
            return;
        }

        $projectId = null;

        foreach ($parents as $column => $class) {
            $found = $class === null ? null : TenantContext::current()->parent($class, $this->getAttributes()[$column], function () use ($class, $column) {
                $parent = $class::query()
                    ->when(in_array(SoftDeletes::class, class_uses_recursive($class), true), fn (Builder $q) => $q->withTrashed())
                    ->find($this->getAttributes()[$column]);

                return $parent === null ? null : [method_exists($parent, 'projectId') ? $parent->projectId() : null];
            });
            $parentProject = $found[0] ?? null;

            if ($found === null || ($projectId !== null && $parentProject !== null && $parentProject !== $projectId)) {
                throw ValidationException::withMessages([$column => ['The selected '.Str::of($column)->beforeLast('_id')->replace('_', ' ').' is invalid.']]);
            }

            $projectId ??= $parentProject;
        }
    }
}
