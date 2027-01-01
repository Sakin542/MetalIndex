<?php

namespace App\Services\Organizations;

use App\Models\Organization;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Metals\MetalLive;
use App\Support\Organizations\SettingsCatalogue;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class OrganizationSettingsService
{
    public function __construct(private readonly ActivityLogger $activity, private readonly MetalLive $metals) {}

    /** Every setting, with the default where nothing was chosen. @return array<string, mixed> */
    public function all(Organization $organization): array
    {
        $defaults = SettingsCatalogue::defaults();

        return TenantContext::current()->run($organization, fn () => array_replace(
            $defaults, array_intersect_key($organization->settings()->pluck('value', 'key')->all(), $defaults),
        ));
    }

    /** What every member needs to show dates, numbers and results. @return array<string, mixed> */
    public function preferences(Organization $organization): array
    {
        // Cached, because every page needs them. Rules like the allowed domains are read fresh with all().
        $settings = TenantContext::current()->run($organization, fn () => TenantCache::remember('settings', 300, fn () => $this->all($organization)));

        return array_intersect_key($settings, array_flip(SettingsCatalogue::PREFERENCES));
    }

    /**
     * @param  array<string, mixed>  $values  Validated by UpdateSettingsRequest.
     * @return array<string, mixed>
     */
    public function update(User $actor, Organization $organization, array $values, string $ability = 'manageSettings'): array
    {
        return OrganizationTransaction::authorized($ability, $actor, $organization, function (Organization $organization, User $actor) use ($values) {
            $current = $this->all($organization);
            $changed = array_filter($values, fn ($value, $key) => $value !== $current[$key], ARRAY_FILTER_USE_BOTH);

            foreach ($changed as $key => $value) {
                $organization->settings()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actor->getKey()]);
            }

            if (array_intersect_key($changed, ['water_unit' => 0, 'soil_sediment_unit' => 0]) !== []) {
                TenantContext::current()->run($organization, fn () => $this->metals->ofOrganization('settings', null, 'units', null));
            }
            if ($changed !== []) {
                DB::afterCommit(fn () => TenantContext::current()->run($organization, fn () => TenantCache::forget('settings')));
                $this->activity->log(
                    'organizations', 'settings_updated', "Changed the settings of {$organization->name}", $organization,
                    array_replace($changed, array_intersect_key($current, $changed)), $changed, actor: $actor, organization: $organization,
                );
            }

            return $this->all($organization);
        });
    }
}
