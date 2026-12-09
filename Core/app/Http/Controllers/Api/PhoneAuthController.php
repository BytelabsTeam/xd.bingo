<?php

namespace App\Http\Controllers\Api;

use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PhoneRegisterRequest;
use App\Http\Requests\Api\PhoneSendCodeRequest;
use App\Http\Requests\Api\PhoneVerifyCodeRequest;
use App\Services\Auth\PhoneOtpService;
use Illuminate\Http\JsonResponse;

class PhoneAuthController extends Controller
{
    public function __construct(
        private readonly PhoneOtpService $phoneOtpService,
    ) {}

    public function sendCode(PhoneSendCodeRequest $request): JsonResponse
    {
        return response()->json(
            $this->phoneOtpService->sendCode($request->validated('phone')),
        );
    }

    public function verifyCode(PhoneVerifyCodeRequest $request): JsonResponse
    {
        return response()->json(
            $this->phoneOtpService->verifyCode(
                $request->validated('phone'),
                $request->validated('code'),
            ),
        );
    }

    public function register(PhoneRegisterRequest $request): JsonResponse
    {
        $resource = $this->phoneOtpService->register(
            $request->validated('registration_token'),
            $request->validated('display_name'),
            Gender::from($request->validated('gender')),
            (string) $request->validated('birth_date'),
            $request->validated('referral_code'),
        );

        return response()->json($resource);
    }
}
