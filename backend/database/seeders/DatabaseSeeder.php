<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed reference data. Accounts are created by registering; promote an
     * administrator with `php artisan metalindex:make-admin {email}`.
     */
    public function run(): void
    {
        $this->call([
            MetalSeeder::class,
            StandardSeeder::class,
        ]);
    }
}
