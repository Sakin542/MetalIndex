<?php

namespace Tests\Feature\Sites;

use App\Models\SamplingSite;
use Tests\Feature\Projects\ProjectTestCase;

abstract class SiteTestCase extends ProjectTestCase
{
    /** What the form needs at least. Inside the study area of the factory? See PlaceTest. */
    protected const SITE = ['site_name' => 'Hazaribagh outfall', 'site_type' => 'river', 'latitude' => '23.7104123', 'longitude' => '90.4074423'];

    /** @param  array<string, mixed>  $values  @return array<string, mixed> The saved site */
    protected function register(array $values = []): array
    {
        return $this->ask('POST', "{$this->path}/sites", [...self::SITE, ...$values])->assertCreated()->json('data');
    }

    protected function versionOf(int $id): int
    {
        return SamplingSite::query()->withTrashed()->findOrFail($id)->version;
    }
}
