<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ApplyReferralRequest;
use App\Services\Referral\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function __construct(
        private readonly ReferralService $referrals,
    ) {}

    public function code(Request $request): JsonResponse
    {
        return response()->json($this->referrals->getCode($request->user()));
    }

    public function apply(ApplyReferralRequest $request): JsonResponse
    {
        return response()->json($this->referrals->apply($request->user(), $request->toDto()));
    }

    public function invites(Request $request): JsonResponse
    {
        return $this->referrals->listInvites($request->user())->response();
    }

    public function rewardsSummary(Request $request): JsonResponse
    {
        return response()->json($this->referrals->rewardsSummary($request->user()));
    }
}
