<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenancyCheck;
use Illuminate\Console\Command;

/** Only reports; nothing is changed. Exit code 1 when something is wrong, so it can run in CI. */
class CheckTenancyCommand extends Command
{
    protected $signature = 'metalindex:check-tenancy';

    protected $description = 'Report records without an organization and links across organizations or projects';

    public function handle(): int
    {
        $problems = TenancyCheck::all();

        if ($problems === []) {
            $this->info('Every record belongs to one organization and no link crosses organizations or projects.');

            return self::SUCCESS;
        }

        $this->error(count($problems).' '.(count($problems) === 1 ? 'problem' : 'problems').' found. Nothing was changed.');
        foreach ($problems as $problem) {
            $this->line("- {$problem}");
        }

        return self::FAILURE;
    }
}
