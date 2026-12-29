<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Tracking\TrackingCodes;
use Illuminate\Console\Command;

/** Can be run as often as you like: a container that has or had a code gets none. */
class CreateTrackingCodesCommand extends Command
{
    protected $signature = 'metalindex:tracking-codes';

    protected $description = 'Create tracking codes for sample containers that have none';

    public function handle(): int
    {
        $this->info(TrackingCodes::forEveryOrganization(Organization::query()->pluck('id')).' tracking codes created.');

        return self::SUCCESS;
    }
}
