<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Custody\Watch;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

class CustodyWatchCommand extends Command
{
    protected $signature = 'metalindex:custody-watch';

    protected $description = 'Find transfers that are not accepted or late, and gaps in the custody of samples';

    public function handle(): int
    {
        $found = 0;
        foreach (Organization::query()->pluck('id') as $id) {
            // One organization with a problem does not stop the others.
            $found += rescue(fn () => TenantContext::current()->run($id, fn () => app(Watch::class)->run()), 0);
        }
        $this->info("{$found} problems found.");

        return self::SUCCESS;
    }
}
