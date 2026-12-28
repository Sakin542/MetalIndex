<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Spatial\SpatialRuns;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** A calculation whose worker was stopped would say "Updating" for ever. */
class RecoverSpatialCommand extends Command
{
    protected $signature = 'metalindex:spatial-recover';

    protected $description = 'Start spatial calculations again that were lost with their worker';

    public function handle(): int
    {
        $found = 0;
        foreach (Organization::query()->pluck('id') as $id) {
            $found += TenantContext::current()->run($id, fn () => app(SpatialRuns::class)->recover());
        }
        $this->info("{$found} calculations were started again.");

        return self::SUCCESS;
    }
}
