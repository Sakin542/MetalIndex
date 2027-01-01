<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrganizationPermission;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\MetalGroup;
use App\Rules\MetalChoice;
use App\Services\Access\ActivityLogger;
use App\Services\Metals\MetalSettings;
use App\Support\Tenancy\TenantRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** /api/v1/metal-groups: lists of metals that people of the organization made for themselves. Not lists of an authority. */
class MetalGroupController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly MetalSettings $settings)
    {
        parent::__construct($activity);
    }

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->settings->groups());
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', HeavyMetal::class);

        return ApiResponse::created(MetalSettings::group($this->settings->saveGroup($this->user(), null, $this->values($request, null))), 'Group saved.');
    }

    public function update(Request $request, MetalGroup $group): JsonResponse
    {
        $this->mayChange($group);
        $version = $request->validate(['version' => ['required', 'integer']])['version'];

        return ApiResponse::success(MetalSettings::group($this->settings->saveGroup($this->user(), $group, $this->values($request, $group), (int) $version)), 'Group saved.');
    }

    public function destroy(MetalGroup $group): JsonResponse
    {
        $this->mayChange($group);
        $this->settings->deleteGroup($this->user(), $group);

        return ApiResponse::success(message: 'Group deleted. Projects keep their metals.');
    }

    /** Whoever made it, and who changes the settings of the organization. */
    private function mayChange(MetalGroup $group): void
    {
        Gate::authorize('create', HeavyMetal::class);
        (int) $group->created_by === $this->user()->getKey() || $this->access()->organization->check(OrganizationPermission::ManageSettings)->allowed()
            || throw ApiException::forbidden('Only the person who made this group, or an administrator, can change it.');
    }

    /** @return array{name: string, description?: string|null, metal_ids: list<int>} */
    private function values(Request $request, ?MetalGroup $group): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', TenantRule::unique(MetalGroup::class, 'name')->ignore($group)], 'description' => ['nullable', 'string', 'max:500'],
            'metal_ids' => ['required', 'array', 'list', 'min:1', 'max:50', MetalChoice::active($group?->items->pluck('heavy_metal_id') ?? [])], 'metal_ids.*' => ['integer', 'distinct'],
        ], ['name.unique' => 'There is a group with this name already.', 'metal_ids.required' => 'Choose at least one metal.']);
    }
}
