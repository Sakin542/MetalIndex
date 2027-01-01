<?php

namespace App\Support\Tenancy;

use App\Exceptions\TenancyException;
use App\Models\Organization;
use Closure;
use Illuminate\Foundation\Bus\PendingDispatch;

/**
 * The current organization. Set by the middleware `tenant` for one request, by the
 * queue for one job, and by run() for one piece of code. It is always put back, so
 * nothing is left over for whatever runs next.
 */
final class TenantContext
{
    private ?int $id = null;

    private ?Organization $organization = null;

    private bool $everything = false;

    /** Parents that were found already, while rememberParents() runs. @var array<string, array{0: ?int}>|null */
    private ?array $parents = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function requireId(string $for = self::class): int
    {
        return $this->id ?? throw TenancyException::notSet($for);
    }

    public function organization(): Organization
    {
        return $this->organization ??= Organization::query()->findOrFail($this->requireId(Organization::class));
    }

    /**
     * Runs trusted code inside an organization.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Organization|int $organization, Closure $callback): mixed
    {
        return $this->within($organization, false, $callback);
    }

    /**
     * Runs trusted code outside any organization, e.g. for a platform log entry.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function platform(Closure $callback): mixed
    {
        return $this->within(null, false, $callback);
    }

    /**
     * Turns the filter off for reading. Only App\Support\Tenancy\AcrossOrganizations may call this; a test checks it.
     *
     * @internal
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function readEverything(Closure $callback): mixed
    {
        return $this->within(null, true, $callback);
    }

    public function seesEverything(): bool
    {
        return $this->everything;
    }

    /**
     * For code that cannot use run(), like queue events. Give the result to restore().
     *
     * @return array{int|null, Organization|null, bool}
     */
    public function enter(Organization|int|null $organization): array
    {
        $before = [$this->id, $this->organization, $this->everything];
        $this->organization = $organization instanceof Organization ? $organization : null;
        $this->id = $organization instanceof Organization ? (int) $organization->getKey() : $organization;
        $this->everything = false;

        return $before;
    }

    /** @param  array{int|null, Organization|null, bool}  $before */
    public function restore(array $before): void
    {
        [$this->id, $this->organization, $this->everything] = $before;
    }

    /**
     * One transaction that writes many records under the same parents: each parent is looked up once.
     *
     * @template T
     *
     * @param  Closure(): T  $callback  With the project locked, so that its records do not move
     * @return T
     */
    public function rememberParents(Closure $callback): mixed
    {
        $before = $this->parents;
        $this->parents ??= [];
        try {
            return $callback();
        } finally {
            $this->parents = $before;
        }
    }

    /**
     * @internal For BelongsToOrganization. Only a parent that was found is remembered, for its organization.
     *
     * @param  Closure(): (array{0: ?int}|null)  $find  The project of the parent in an array, or NULL when there is none
     * @return array{0: ?int}|null
     */
    public function parent(string $class, int|string $id, Closure $find): ?array
    {
        $key = "{$this->id}|{$class}|{$id}";
        $found = $this->parents[$key] ?? $find();
        $found !== null && $this->parents !== null && $this->parents[$key] = $found;

        return $found;
    }

    private function within(Organization|int|null $organization, bool $everything, Closure $callback): mixed
    {
        $before = $this->enter($organization);
        $this->everything = $everything;

        try {
            $result = $callback();

            // Laravel queues Job::dispatch() when this object is destroyed: let go of it here,
            // while the organization is still set, not later in the code of the caller.
            return $result instanceof PendingDispatch ? $result = null : $result;
        } finally {
            $this->restore($before);
        }
    }
}
