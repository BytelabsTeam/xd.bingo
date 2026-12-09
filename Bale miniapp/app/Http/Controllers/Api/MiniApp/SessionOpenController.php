<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Services\BotProduct\BotWelcomeSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bumps the bot private chat (same welcome as /start) when the Mini App opens,
 * so the bot stays near the top of the user's chat list.
 */
class SessionOpenController extends ApiController
{
    public function __construct(
        private readonly BotWelcomeSender $welcomeSender,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $externalUserId = $this->externalUserId($request);

            try {
                $sent = $this->welcomeSender->sendWelcomeThrottled($externalUserId);
            } catch (\Throwable) {
                // Best-effort ranking bump — never fail Mini App bootstrap.
                return ['sent' => false];
            }

            return ['sent' => $sent];
        });
    }
}
