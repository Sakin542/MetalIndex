<?php

namespace App\Repositories;

use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Reads the activity log and the login history. Nothing here can change an entry. */
class AccessLogRepository
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ActivityLog>
     */
    public function activity(array $filters): Builder
    {
        return $this->between(ActivityLog::query(), $filters)
            ->with('user')
            ->when($filters['user'] ?? null, fn (Builder $q, string $user) => $q
                ->whereHas('user', fn (Builder $u) => $this->nameOrEmail($u, $user)))
            ->when($filters['user_id'] ?? null, fn (Builder $q, $id) => $q->where('user_id', $id))
            ->when($filters['subject_user_id'] ?? null, fn (Builder $q, $id) => $q->where('subject_type', 'user')->where('subject_id', $id))
            ->when($filters['action'] ?? null, fn (Builder $q, string $action) => $q->where('action', $action))
            ->latest('id');
    }

    /** @return list<string> */
    public function actions(): array
    {
        return ActivityLog::query()->toBase()->distinct()->orderBy('action')->pluck('action')->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<LoginHistory>
     */
    public function logins(array $filters): Builder
    {
        return $this->between(LoginHistory::query(), $filters)
            ->with('user')
            ->when($filters['user'] ?? null, fn (Builder $q, string $user) => $q->where(fn (Builder $w) => $w
                ->where('email', 'like', $this->term($user))
                ->orWhereHas('user', fn (Builder $u) => $this->nameOrEmail($u, $user))))
            ->when($filters['user_id'] ?? null, fn (Builder $q, $id) => $q->where('user_id', $id))
            ->when($filters['result'] ?? null, fn (Builder $q, string $result) => $q->where('successful', $result === 'success'))
            ->latest('id');
    }

    /** Whether this person already looked at the same list in the last ten minutes (paging, refreshing). */
    public function viewedLogins(User $user, array $filters): bool
    {
        return ActivityLog::query()->where('user_id', $user->getKey())->where('action', 'login_history_viewed')
            ->where('created_at', '>=', now()->subMinutes(10))->get(['new_values'])
            ->contains(fn (ActivityLog $log) => ($log->new_values['filters'] ?? []) == $filters);
    }

    private function between(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('created_at', '<=', Carbon::parse($to)->endOfDay()));
    }

    private function nameOrEmail(Builder $query, string $search): Builder
    {
        return $query->withTrashed()->where(fn (Builder $q) => $q
            ->where('name', 'like', $this->term($search))
            ->orWhere('email', 'like', $this->term($search)));
    }

    private function term(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
