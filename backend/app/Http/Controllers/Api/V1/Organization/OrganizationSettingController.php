<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\UpdateSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Services\Organizations\OrganizationSettingsService;
use Illuminate\Http\JsonResponse;

/** /api/v1/organizations/{organization}/settings */
class OrganizationSettingController extends Controller
{
    public function __construct(private readonly OrganizationSettingsService $settings) {}

    public function show(Organization $organization): JsonResponse
    {
        return ApiResponse::success(['settings' => $this->settings->all($organization)], 'Settings retrieved successfully');
    }

    public function update(UpdateSettingsRequest $request, Organization $organization): JsonResponse
    {
        return ApiResponse::success(['settings' => $this->settings->update($request->user(), $organization, $request->settings())], 'The settings were saved.');
    }
}
