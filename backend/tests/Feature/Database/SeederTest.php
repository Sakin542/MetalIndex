<?php

namespace Tests\Feature\Database;

use App\Models\HeavyMetal;
use App\Models\Permission;
use App\Models\PollutionIndex;
use App\Models\Role;
use App\Models\Standard;
use App\Models\StandardLimit;
use App\Models\User;
use App\Support\Access\PermissionCatalogue;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_are_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $counts = [Role::count(), Permission::count(), HeavyMetal::count(), PollutionIndex::count(), Standard::count(), StandardLimit::count()];

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($counts, [Role::count(), Permission::count(), HeavyMetal::count(), PollutionIndex::count(), Standard::count(), StandardLimit::count()]);
        $this->assertSame([7, count(PermissionCatalogue::slugs()), 12, 8, 15, 130], $counts);
    }

    public function test_the_requested_catalogues_are_seeded(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['Pb', 'Cd', 'Cr', 'As', 'Hg', 'Ni', 'Cu', 'Zn', 'Fe', 'Mn'] as $symbol) {
            $this->assertDatabaseHas('heavy_metals', ['symbol' => $symbol, 'is_active' => true]);
        }

        $this->assertEqualsCanonicalizing(
            ['HPI', 'HEI', 'CF', 'PLI', 'EF', 'IGEO', 'NEMEROW', 'CUSTOM'],
            PollutionIndex::pluck('code')->all(),
        );
    }

    public function test_no_operational_or_fabricated_data_is_seeded(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::count());
        $this->assertDatabaseEmpty('samples');
        $this->assertDatabaseEmpty('measurements');
        $this->assertDatabaseEmpty('organizations');

        // Every seeded reference value is traceable to a source publication.
        $this->assertSame(0, StandardLimit::whereNull('source_reference')->count());
    }

    public function test_permissions_follow_the_documented_role_mapping(): void
    {
        $this->seed(PermissionSeeder::class);

        $viewer = Role::where('slug', 'viewer')->first();
        $admin = Role::where('slug', 'admin')->first();

        $this->assertFalse($viewer->permissions->pluck('slug')->contains('measurements.create'));
        $this->assertTrue($viewer->permissions->pluck('slug')->contains('projects.view'));
        $this->assertSame(Permission::count(), $admin->permissions()->count());
        // Retired in STEP 06: kept in the table, but without any permission.
        $this->assertSame(0, Role::where('slug', 'super_admin')->first()->permissions()->count());
    }
}
