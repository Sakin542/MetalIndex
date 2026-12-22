<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function __construct(private readonly EmailVerificationService $verification) {}

    /**
     * GET /auth/email/verify/{id}/{hash}?expires=..&signature=..
     *
     * Public: the signed link itself is the proof, so it works even if the
     * link is opened in a browser where the user is not signed in.
     */
    public function verify(Request $request, string $id, string $hash): JsonResponse
    {
        $verified = $this->verification->verify($request, $id, $hash);

        return ApiResponse::success(
            ['already_verified' => ! $verified],
            $verified ? 'Your email address has been verified.' : 'Your email address was already verified.',
        );
    }

    /** POST /auth/email/verification-notification (authenticated) */
    public function resend(Request $request): JsonResponse
    {
        $sent = $this->verification->resend($request->user());

        return ApiResponse::success(
            ['already_verified' => ! $sent],
            $sent ? 'A new verification link has been sent to your email address.' : 'Your email address is already verified.',
        );
    }
}
