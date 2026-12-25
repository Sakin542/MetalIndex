<?php

namespace App\Repositories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Data access for user management. */
class UserRepository
{
    public const SORTS = ['name', 'email', 'status', 'created_at', 'last_login_at'];

    /**
     * @param  array{search?: string|null, role?: string|null, status?: string|null, sort?: string|null, direction?: string|null}  $filters
     * @return Builder<User>
     */
    public function query(array $filters): Builder
    {
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? ($sort === 'created_at' ? 'desc' : 'asc');

        return User::query()
            ->with('roles')
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('affiliation', 'like', $term));
            })
            ->when($filters['role'] ?? null, fn (Builder $q, string $role) => $q->withRole($role))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderBy($sort, $direction)
            ->orderBy('id');
    }

    /** @return array{total: int, by_role: array<string, int>, by_status: array<string, int>} */
    public function counts(): array
    {
        $byStatus = User::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $byRole = Role::query()->withCount('users')->pluck('users_count', 'slug');

        return [
            'total' => (int) $byStatus->sum(),
            'by_role' => collect(UserRole::assignable())->mapWithKeys(fn (UserRole $r) => [$r->value => (int) ($byRole[$r->value] ?? 0)])->all(),
            'by_status' => collect(UserStatus::cases())->mapWithKeys(fn (UserStatus $s) => [$s->value => (int) ($byStatus[$s->value] ?? 0)])->all(),
        ];
    }
}
