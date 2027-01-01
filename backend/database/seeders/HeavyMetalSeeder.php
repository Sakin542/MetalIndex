<?php

namespace Database\Seeders;

use App\Services\Metals\MetalInstaller;
use Illuminate\Database\Seeder;

/** The standard metals with their sources (StandardMetals). Running it again changes nothing, and never what a person changed. */
class HeavyMetalSeeder extends Seeder
{
    public function run(MetalInstaller $installer): void
    {
        $installer->run();
    }
}
