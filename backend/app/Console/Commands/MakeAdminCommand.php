<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Access\PermissionSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Public registration can never create administrators. This command makes an
 * existing, verified account the first one, from the server's command line:
 *
 *   php artisan metalindex:make-admin someone@example.org
 *
 * Once there is an active administrator, more are appointed in the app. --force
 * overrides that, for when every administrator lost access to their account.
 */
class MakeAdminCommand extends Command
{
    protected $signature = 'metalindex:make-admin
        {email : Email address of an existing, verified account}
        {--force : Also when an active administrator already exists}';

    protected $description = 'Make an existing, verified MetalIndex account the first administrator';

    public function handle(ActivityLogger $activity, PermissionSync $permissions): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        $problem = match (true) {
            $user === null => "No account found for {$email}. Register it first, then run this command again.",
            ! $user->hasVerifiedEmail() => "{$email} is not verified yet. Open the link in the verification email first.",
            ! $user->isActive() => "The account {$email} is {$user->status->value}. Only an active account can become an administrator.",
            default => null,
        };

        if ($problem !== null) {
            $this->error($problem);

            return self::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->info("{$email} is already an administrator.");

            return self::SUCCESS;
        }

        $adminExists = User::query()->withRole(UserRole::Admin)
            ->where('status', UserStatus::Active)->whereNotNull('email_verified_at')->exists();

        if ($adminExists && ! $this->option('force')) {
            $this->error('There is already an active administrator, who can assign this role under Users. Use --force to do it here anyway.');

            return self::FAILURE;
        }

        // An administrator without permissions could do nothing, so make sure they exist.
        $permissions->sync();

        DB::transaction(function () use ($user, $activity) {
            Role::lockAdminChanges();
            $old = $user->primaryRole();
            $user->setRole(UserRole::Admin);
            $activity->log(
                'users', 'role_changed', "Made {$user->name} an administrator from the command line",
                $user, ['role' => $old?->value], ['role' => UserRole::Admin->value], 'metalindex:make-admin',
            );
        });

        $this->info("{$email} is now an administrator.");

        return self::SUCCESS;
    }
}
