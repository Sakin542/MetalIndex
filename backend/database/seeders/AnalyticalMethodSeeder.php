<?php

namespace Database\Seeders;

use App\Services\Laboratory\MethodInstaller;
use Illuminate\Database\Seeder;

/** The published methods with their sources (StandardMethods). Running it again changes nothing. */
class AnalyticalMethodSeeder extends Seeder
{
    public function run(MethodInstaller $installer): void
    {
        $installer->run();
    }
}
