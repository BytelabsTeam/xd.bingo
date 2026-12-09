<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram-only support contact — arms bot hand-off and closes the Mini App.
 * Does not resolve Core support session (retired member HTTP).
 */
class SupportController extends ApiController
{
    public function __construct(
        private readonly SupportTicketService $ticketService,
    ) {}

    /**
     * Start the bot support flow and close the Mini App so the user continues in Telegram chat.
     */
    public function contact(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $externalUserId = $this->externalUserId($request);

            // Skip Core GET /support/session (retired member HTTP) — Telegram hand-off only.
            $this->ticketService->beginTicket($externalUserId, resolveCoreSession: false);

            return [
                'session_id' => null,
                'support_url' => null,
                'close_miniapp' => true,
            ];
        });
    }
}
