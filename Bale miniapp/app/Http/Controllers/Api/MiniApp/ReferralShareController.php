<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\MiniApp\Referral\PrepareReferralShareRequest;
use App\Services\MiniApp\Referral\ReferralPreparedShareService;
use Illuminate\Http\JsonResponse;

/**
 * Prepares a Telegram PreparedInlineMessage for Mini App WebApp.shareMessage().
 */
class ReferralShareController extends ApiController
{
    public function __construct(
        private readonly ReferralPreparedShareService $preparedShare,
    ) {}

    public function prepare(PrepareReferralShareRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            return $this->preparedShare->prepare(
                $this->externalUserId($request),
                $request->shareUrl(),
                $request->referralCode(),
            );
        });
    }
}
