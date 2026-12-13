<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed reference data. User accounts and roles arrive with STEP 04.
     */
    public function run(): void
    {
        $this->call([
            MetalSeeder::class,
            StandardSeeder::class,
        ]);
    }
}
