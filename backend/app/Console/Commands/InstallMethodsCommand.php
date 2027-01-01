<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Laboratory\MethodInstaller;
use Illuminate\Console\Command;

/** The same as the seeder, and names the administrator who checked the methods of this release against their documents. */
class InstallMethodsCommand extends Command
{
    protected $signature = 'metalindex:install-methods {--checked-by= : Email address of the administrator who checked them}';

    protected $description = 'Add the published analytical methods with their sources';

    public function handle(MethodInstaller $installer): int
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
