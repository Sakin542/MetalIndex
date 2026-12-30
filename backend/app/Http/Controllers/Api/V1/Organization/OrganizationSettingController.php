<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\UpdateSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Organizations\SettingsCatalogue;
use Illuminate\Support\Arr;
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

    public function showField(Organization $organization): JsonResponse
    {
        return ApiResponse::success(['settings' => Arr::only($this->settings->all($organization), SettingsCatalogue::field())], 'Settings retrieved successfully');
    }

    public function updateField(UpdateSettingsRequest $request, Organization $organization): JsonResponse
    {
        $settings = $this->settings->update($request->user(), $organization, $request->settings(), 'manageFieldSettings');

        return ApiResponse::success(['settings' => Arr::only($settings, SettingsCatalogue::field())], 'The settings were saved.');
    }
}
