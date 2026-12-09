<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\MiniApp\Chat\UpdateChatPresenceRequest;
use App\Services\MiniApp\Chat\ChatPresenceStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram-only chat presence — skips bot push while the member is viewing a thread.
 * Chat REST/WS go directly to Core (contract 2.14.0).
 */
class ChatController extends ApiController
{
    public function __construct(
        private readonly ChatPresenceStore $presence,
    ) {}

    public function updatePresence(UpdateChatPresenceRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->presence->touch(
                $this->externalUserId($request),
                $request->sessionId(),
            );

            return ['ok' => true];
        });
    }

    public function clearPresence(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->presence->clear($this->externalUserId($request));

            return ['ok' => true];
        });
    }
}
