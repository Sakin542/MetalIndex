<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Reference data only. Every seeder is idempotent (safe to run again) and
     * none creates users, projects or measurements. Promote an administrator
     * with `php artisan metalindex:make-admin {email}`.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            HeavyMetalSeeder::class,
            AnalyticalMethodSeeder::class,
            PollutionIndexSeeder::class,
            ReferenceStandardSeeder::class,
        ]);
    }
}
