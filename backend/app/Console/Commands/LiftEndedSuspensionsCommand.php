<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Access\UserAccessService;
use Illuminate\Console\Command;

/** Scheduled (routes/console.php), so the user list shows the right status even before a user signs in. */
class LiftEndedSuspensionsCommand extends Command
{
    protected $signature = 'metalindex:lift-suspensions';

    protected $description = 'Activate accounts whose suspension reached its end date';

    public function handle(UserAccessService $access): int
    {
        $count = 0;

        User::query()
            ->where('status', UserStatus::Suspended)
            ->where('suspended_until', '<=', now())
            ->eachById(function (User $user) use ($access, &$count) {
                $access->liftSuspensionIfEnded($user);
                $count++;
            });

        $this->info("Suspensions ended: {$count}.");

        return self::SUCCESS;
    }
}
