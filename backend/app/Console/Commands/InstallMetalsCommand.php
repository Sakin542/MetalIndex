<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Metals\MetalInstaller;
use Illuminate\Console\Command;

/** The same as the seeder, and names the administrator who checked the values of this release against their sources. */
class InstallMetalsCommand extends Command
{
    protected $signature = 'metalindex:install-metals {--checked-by= : Email address of the administrator who checked the values}';

    protected $description = 'Add the standard metals with their sources, without changing what a person changed';

    public function handle(MetalInstaller $installer): int
    {
        $email = $this->option('checked-by');
        $checker = $email === null ? null : User::query()->where('email', mb_strtolower(trim($email)))->first();
        if ($email !== null && ($checker === null || ! $checker->isAdmin())) {
            $this->error('That is not the account of an administrator.');

            return self::FAILURE;
        }
        $report = $installer->run($checker);
        $this->line($report === [] ? 'Everything was there already.' : implode("\n", $report));

        return self::SUCCESS;
    }
}
