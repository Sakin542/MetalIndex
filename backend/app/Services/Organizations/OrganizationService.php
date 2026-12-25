<?php

namespace App\Services\Organizations;

use App\Enums\OrganizationStatus;
use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** The organization record itself: profile, logo and status. */
class OrganizationService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>  $attributes */
    public function create(User $actor, array $attributes): Organization
    {
        return DB::transaction(function () use ($actor, $attributes) {
            $organization = Organization::query()->create($attributes);
            $this->activity->log(
                'organizations', 'organization_created', "Created the organization {$organization->name}",
                $organization, null, $this->plain($attributes), actor: $actor, organization: $organization,
            );

            return $organization;
        });
    }

    /** @param  array<string, mixed>  $attributes */
    public function update(User $actor, Organization $organization, array $attributes): Organization
    {
        return OrganizationTransaction::authorized('update', $actor, $organization, function (Organization $organization, User $actor) use ($attributes) {
            $before = $organization->only(array_keys($attributes));
            $organization->fill($attributes);
            $changed = array_keys($organization->getDirty());

            if ($changed !== []) {
                $organization->save();
                $this->activity->log(
                    'organizations', 'organization_updated', "Edited the profile of {$organization->name}", $organization,
                    $this->plain(array_intersect_key($before, array_flip($changed))), $this->plain($organization->only($changed)),
                    actor: $actor, organization: $organization,
                );
            }

            return $organization;
        });
    }

    public function suspend(User $actor, Organization $organization, string $reason): Organization
    {
        return $this->changeStatus('suspend', $actor, $organization, OrganizationStatus::Suspended, [OrganizationStatus::Active], $reason);
    }

    public function archive(User $actor, Organization $organization, ?string $reason): Organization
    {
        return $this->changeStatus('archive', $actor, $organization, OrganizationStatus::Archived, [OrganizationStatus::Active, OrganizationStatus::Suspended], $reason);
    }

    public function restore(User $actor, Organization $organization): Organization
    {
        return $this->changeStatus('restore', $actor, $organization, OrganizationStatus::Active, [OrganizationStatus::Suspended, OrganizationStatus::Archived], null);
    }

    public function storeLogo(User $actor, Organization $organization, UploadedFile $logo): Organization
    {
        return TenantContext::current()->run($organization, function () use ($actor, $organization, $logo) {
            $path = TenantFiles::store($logo, 'logos');

            try {
                return $this->replaceLogo($actor, $organization, $path);
            } catch (\Throwable $e) {
                TenantFiles::delete($path);

                throw $e;
            }
        });
    }

    public function deleteLogo(User $actor, Organization $organization): Organization
    {
        return $this->replaceLogo($actor, $organization, null);
    }

    private function replaceLogo(User $actor, Organization $organization, ?string $path): Organization
    {
        [$organization, $old] = OrganizationTransaction::authorized('update', $actor, $organization, function (Organization $organization, User $actor) use ($path) {
            $old = $organization->logo_path;
            $organization->forceFill(['logo_path' => $path])->save();
            $this->activity->log(
                'organizations', $path === null ? 'logo_removed' : 'logo_changed',
                ($path === null ? 'Removed' : 'Changed')." the logo of {$organization->name}", $organization,
                ['logo' => $old !== null], ['logo' => $path !== null], actor: $actor, organization: $organization,
            );

            return [$organization, $old];
        });
        TenantContext::current()->run($organization, fn () => TenantFiles::delete($old));

        return $organization;
    }

    /** @param  list<OrganizationStatus>  $from */
    private function changeStatus(string $ability, User $actor, Organization $organization, OrganizationStatus $to, array $from, ?string $reason): Organization
    {
        return OrganizationTransaction::authorized($ability, $actor, $organization, function (Organization $organization, User $actor) use ($to, $from, $reason) {
            $old = $organization->status;

            if (! in_array($old, $from, true)) {
                throw ApiException::conflict("This organization is {$old->value} already.");
            }

            $organization->forceFill(['status' => $to])->save();
            [$action, $verb] = match ($to) {
                OrganizationStatus::Active => ['organization_restored', 'Restored'],
                OrganizationStatus::Suspended => ['organization_suspended', 'Suspended'],
                OrganizationStatus::Archived => ['organization_archived', 'Archived'],
            };
            $this->activity->log(
                'organizations', $action, "{$verb} the organization {$organization->name}", $organization,
                ['status' => $old->value], ['status' => $to->value], $reason, $actor, $organization,
            );

            return $organization;
        });
    }

    /** @param  array<string, mixed>  $values */
    private function plain(array $values): array
    {
        return array_map(fn ($value) => $value instanceof \BackedEnum ? $value->value : $value, $values);
    }
}
