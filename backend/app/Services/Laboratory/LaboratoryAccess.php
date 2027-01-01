<?php

namespace App\Services\Laboratory;

use App\Enums\LaboratoryRole;
use App\Exceptions\ApiException;
use App\Models\ProjectMember;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may do what in a laboratory. Two things decide: whether the person runs the
 * organization, and their role in this laboratory. The platform role only opens the pages.
 *
 * A person who works in a laboratory and in no project sees their own laboratories only.
 */
final class LaboratoryAccess
{
    private ?bool $onlyOwn = null;

    private function __construct(public readonly ProjectAccess $access) {}

    public static function for(User $user): self
    {
        return new self(ProjectAccess::for($user));
    }

    public static function of(ProjectAccess $access): self
    {
        return new self($access);
    }

    /** Profiles, capabilities, instruments and accreditation. */
    public function reads(): bool
    {
        return $this->access->organization->support !== null || $this->access->may('laboratories.view');
    }

    public function sees(int $laboratory): bool
    {
        return $this->reads() && (! $this->onlyOwn() || $this->role($laboratory) !== null);
    }

    /** @param  Builder<\Illuminate\Database\Eloquent\Model>  $query */
    public function limit(Builder $query, string $column): void
    {
        $this->onlyOwn() && $query->whereIn($column, $this->access->laboratoryIds());
    }

    /**
     * Outside a laboratory nobody learns that a draft exists.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  \Closure(Builder<\Illuminate\Database\Eloquent\Model>): mixed  $finished  What everybody else sees
     */
    public function limitDrafts(Builder $query, string $column, \Closure $finished): void
    {
        $this->access->runsOrganization() || $this->access->organization->support !== null
            || $query->where(fn (Builder $q) => $q->whereIn($column, $this->access->laboratoryIds())->orWhere($finished));
    }

    public function role(int $laboratory): ?LaboratoryRole
    {
        return $this->access->laboratoryRoles()[$laboratory] ?? null;
    }

    /** Create, suspend and archive laboratories, and name their managers. */
    public function runs(): bool
    {
        return $this->access->runsOrganization() && $this->open();
    }

    public function manages(int $laboratory): bool
    {
        return $this->runs() || $this->is($laboratory, LaboratoryRole::Manager);
    }

    /** Methods, accreditation and reports. */
    public function reviews(int $laboratory): bool
    {
        return $this->runs() || $this->is($laboratory, LaboratoryRole::Manager, LaboratoryRole::Quality);
    }

    /** Logbook, drafts of methods and uploads of reports. */
    public function works(int $laboratory): bool
    {
        return $this->runs() || $this->is($laboratory, LaboratoryRole::Manager, LaboratoryRole::Analyst);
    }

    /** SOPs, validation documents and the work of the laboratory: its own people and whoever runs the organization. */
    public function inside(int $laboratory): bool
    {
        return $this->access->runsOrganization() || $this->access->organization->support !== null || $this->role($laboratory) !== null;
    }

    private function is(int $laboratory, LaboratoryRole ...$roles): bool
    {
        return $this->open() && $this->access->may('laboratories.view') && in_array($this->role($laboratory), $roles, true);
    }

    private function open(): bool
    {
        return $this->access->organization->allowUnlessReadOnly()->allowed();
    }

    private function onlyOwn(): bool
    {
        return $this->onlyOwn ??= ! $this->access->seesAll() && $this->access->laboratoryIds() !== [] && ProjectMember::query()->where('user_id', $this->access->user->getKey())->doesntExist();
    }

    public static function refuse(string $why = 'Your role in this laboratory does not allow this.'): never
    {
        throw ApiException::forbidden($why);
    }
}
