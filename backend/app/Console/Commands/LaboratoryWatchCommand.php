<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Laboratory\LaboratoryWatch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

class LaboratoryWatchCommand extends Command
{
    protected $signature = 'metalindex:laboratory-watch';

    protected $description = 'Tell people once about calibrations, authorizations and accreditation that end soon or are over';

    public function handle(): int
    {
        $told = 0;
        foreach (Organization::query()->pluck('id') as $id) {
            // One organization with a problem does not stop the others.
            $told += rescue(fn () => TenantContext::current()->run($id, fn () => app(LaboratoryWatch::class)->run()), 0);
        }
        $this->info("{$told} reminders sent.");

        return self::SUCCESS;
    }
}
