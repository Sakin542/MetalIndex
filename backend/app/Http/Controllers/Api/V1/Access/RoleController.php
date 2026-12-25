<?php

namespace App\Http\Controllers\Api\V1\Access;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\UpdateRolePermissionsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Access\RolePermissionService;
use App\Support\Access\PermissionCatalogue;
use Illuminate\Http\JsonResponse;

/** /api/v1/roles: the permission matrix. */
class RoleController extends Controller
{
    public function __construct(private readonly RolePermissionService $service) {}

    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions')->withCount('users')
            ->whereIn('slug', UserRole::assignableValues())->get()
            ->sortBy(fn (Role $role) => $role->systemRole()->rank())->values();

        return ApiResponse::success([
            'roles' => $roles->map($this->present(...))->all(),
            'groups' => self::groups(Permission::query()->orderBy('id')->get()),
        ], 'Roles retrieved successfully');
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role): JsonResponse
    {
        $role = $this->service->update(
            $request->user(), $this->assignable($role), $request->validated('permissions'),
            $request->validated('reason'), $request->validated('loaded_permissions'),
        );

        return ApiResponse::success($this->present($role->loadCount('users')), "Permissions of {$role->name} saved.");
    }

    public function reset(UpdateRolePermissionsRequest $request, Role $role): JsonResponse
    {
        $role = $this->service->reset($request->user(), $this->assignable($role), $request->validated('reason'));

        return ApiResponse::success($this->present($role->loadCount('users')), "{$role->name} is back to its default permissions.");
    }

    /**
     * @param  iterable<Permission>  $permissions
     * @return list<array<string, mixed>>
     */
    public static function groups(iterable $permissions): array
    {
        return collect($permissions)
            ->filter(fn (Permission $p) => isset(PermissionCatalogue::GROUP_LABELS[$p->module]))
            ->groupBy('module')
            ->sortBy(fn ($group, string $module) => array_search($module, array_keys(PermissionCatalogue::GROUP_LABELS), true))
            ->map(fn ($group, string $module) => [
                'key' => $module,
                'label' => PermissionCatalogue::GROUP_LABELS[$module],
                'permissions' => $group->map(fn (Permission $p) => [
                    'slug' => $p->slug,
                    'name' => $p->name,
                    'description' => $p->description,
                    'is_available' => $p->is_available,
                    'available_in_step' => $p->available_in_step,
                ])->values()->all(),
            ])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function present(Role $role): array
    {
        $slugs = $role->permissions->pluck('slug')->sort()->values()->all();
        $defaults = PermissionCatalogue::defaultsFor($role->systemRole());
        $isAdmin = $role->slug === UserRole::Admin->value;

        return [
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'users_count' => $role->users_count,
            'permissions' => $slugs,
            'is_default' => array_diff($slugs, $defaults) === [] && array_diff($defaults, $slugs) === [],
            // Cells that cannot be changed: always on for Admin, always off for the others.
            'locked_on' => $isAdmin ? PermissionCatalogue::ADMIN_LOCKED : [],
            'locked_off' => $isAdmin ? [] : PermissionCatalogue::ADMIN_ONLY,
        ];
    }

    private function assignable(Role $role): Role
    {
        abort_unless(in_array($role->slug, UserRole::assignableValues(), true), 404);

        return $role;
    }
}
