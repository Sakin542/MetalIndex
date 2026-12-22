<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Public registration can never create administrators. This command promotes
 * an existing (registered) account from the server's command line:
 *
 *   php artisan metalindex:make-admin researcher@example.org
 */
class MakeAdminCommand extends Command
{
    protected $signature = 'metalindex:make-admin {email : Email address of an existing account}';

    protected $description = 'Give an existing MetalIndex account the administrator role';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No account found for {$email}. Register it first, then run this command again.");

            return self::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->info("{$email} is already an administrator.");

            return self::SUCCESS;
        }

        $user->forceFill(['role' => UserRole::Admin])->save();
        $this->info("{$email} is now an administrator.");

        if (! $user->hasVerifiedEmail()) {
            $this->warn('The email address is not verified yet; admin-only routes also require a verified email.');
        }

        return self::SUCCESS;
    }
}
