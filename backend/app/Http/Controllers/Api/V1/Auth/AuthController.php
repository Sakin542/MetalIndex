<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/auth: registration, login, logout and the signed-in user's account.
 *
 * Cookie-based Sanctum SPA authentication: the frontend first calls
 * GET /sanctum/csrf-cookie, then sends requests with credentials and the
 * X-XSRF-TOKEN header.
 */
class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    /** POST /auth/register */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request, $request->userAttributes(), $request->requestedRole());

        return ApiResponse::success(
            [
                'user' => new UserResource($user),
                'authenticated' => $request->user('web') !== null,
            ],
            'Registration successful. We sent a verification link to your email address.',
            201,
        );
    }

    /** POST /auth/login */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->login(
            $request,
            $request->validated('email'),
            $request->validated('password'),
            $request->boolean('remember'),
        );

        return ApiResponse::success(['user' => new UserResource($user)], 'Login successful.');
    }

    /** POST /auth/logout */
    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request);

        return ApiResponse::success(null, 'You have been logged out.');
    }

    /** GET /auth/me */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(['user' => new UserResource($request->user())], 'Authenticated user retrieved.');
    }

    /** PUT /auth/profile */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->auth->updateProfile($request->user(), $request->userAttributes());

        return ApiResponse::success(['user' => new UserResource($user)], 'Profile updated successfully.');
    }

    /** PUT /auth/change-password */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->auth->changePassword($request, $request->user(), $request->validated('password'));

        return ApiResponse::success(null, 'Password changed successfully. Your other sessions have been signed out.');
    }
}
