<?php

namespace App\Console\Commands;

use App\Services\Organizations\SupportAccessService;
use Illuminate\Console\Command;

/** Access ends at the exact time anyway; this writes the end into the record and the activity log. */
class EndSupportVisitsCommand extends Command
{
    protected $signature = 'metalindex:end-support-visits';

    protected $description = 'Close support visits whose time is over';

    public function handle(SupportAccessService $visits): int
    {
        $this->info("{$visits->endOverdue()} visits were closed.");

        return self::SUCCESS;
    }
}
