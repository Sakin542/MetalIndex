<?php

namespace App\Services\Access;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the audit trail: who, what, when, IP address, old value, new value, reason.
 *
 * Callers pass only the values that changed. Passwords, tokens and invitation
 * links must never be passed in.
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  User|null  $actor  Defaults to the signed-in user; none = the system itself.
     * @param  Organization|null  $organization  Whose activity list shows the entry. Defaults to the current one; none = the platform's.
     */
    public function log(
        string $module,
        string $action,
        string $description,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        ?User $actor = null,
        ?Organization $organization = null,
    ): ActivityLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $userAgent = $request?->userAgent();

        $write = fn () => ActivityLog::query()->create([
            'user_id' => $actor?->getKey() ?? Auth::id(),
            'module' => $module,
            'action' => $action,
            'description' => $description,
            'reason' => $reason,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
        ]);

        return $organization === null ? $write() : TenantContext::current()->run($organization, $write);
    }

    /** For changes no person made, e.g. a suspension that reached its end date. */
    public function system(string $module, string $action, string $description, Model $subject, ?array $old = null, ?array $new = null): ActivityLog
    {
        return ActivityLog::query()->create([
            'user_id' => null,
            'module' => $module,
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
