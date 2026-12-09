<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminOtpSendRequest;
use App\Http\Requests\Api\Admin\AdminOtpVerifyRequest;
use App\Services\Admin\AdminOtpAuthService;
use Illuminate\Http\JsonResponse;

class AdminAuthController extends Controller
{
    public function __construct(
        private readonly AdminOtpAuthService $authService,
    ) {}

    public function sendOtp(AdminOtpSendRequest $request): JsonResponse
    {
        return response()->json(
            $this->authService->send(
                $request->validated('external_user_id'),
                $request->platform(),
            )
        );
    }

    public function verifyOtp(AdminOtpVerifyRequest $request): JsonResponse
    {
        return response()->json(
            $this->authService->verify(
                $request->validated('external_user_id'),
                $request->validated('code'),
                $request->platform(),
            )
        );
    }
}
