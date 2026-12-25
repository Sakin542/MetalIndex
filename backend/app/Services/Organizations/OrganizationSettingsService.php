<?php

namespace App\Services\Organizations;

use App\Models\Organization;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Organizations\SettingsCatalogue;

class OrganizationSettingsService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** Every setting, with the default where nothing was chosen. @return array<string, mixed> */
    public function all(Organization $organization): array
    {
        $defaults = SettingsCatalogue::defaults();

        return array_replace($defaults, array_intersect_key($organization->settings()->pluck('value', 'key')->all(), $defaults));
    }

    /** What every member needs to show dates, numbers and results. @return array<string, mixed> */
    public function preferences(Organization $organization): array
    {
        return array_intersect_key($this->all($organization), array_flip(SettingsCatalogue::PREFERENCES));
    }

    /**
     * @param  array<string, mixed>  $values  Validated by UpdateSettingsRequest.
     * @return array<string, mixed>
     */
    public function update(User $actor, Organization $organization, array $values): array
    {
        return OrganizationTransaction::authorized('manageSettings', $actor, $organization, function (Organization $organization, User $actor) use ($values) {
            $current = $this->all($organization);
            $changed = array_filter($values, fn ($value, $key) => $value !== $current[$key], ARRAY_FILTER_USE_BOTH);

            foreach ($changed as $key => $value) {
                $organization->settings()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actor->getKey()]);
            }

            if ($changed !== []) {
                $this->activity->log(
                    'organizations', 'settings_updated', "Changed the settings of {$organization->name}", $organization,
                    array_replace($changed, array_intersect_key($current, $changed)), $changed, actor: $actor, organization: $organization,
                );
            }

            return $this->all($organization);
        });
    }
}
