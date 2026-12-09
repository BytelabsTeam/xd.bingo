<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SupportSendMessageRequest;
use App\Services\Support\SupportChatService;
use App\Services\Support\SupportSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function __construct(
        private readonly SupportSessionService $sessions,
        private readonly SupportChatService $supportChat,
    ) {}

    public function session(Request $request): JsonResponse
    {
        return response()->json(
            $this->sessions->resolveOrCreateSession($request->user()),
        );
    }

    public function sendMessage(SupportSendMessageRequest $request): JsonResponse
    {
        return response()->json(
            $this->supportChat->sendMessage($request->user(), $request->toDto()),
            202,
        );
    }

    public function listSessions(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->sessions->listSessionsForAgent(
            $request->user(),
            (int) $request->query('per_page', 30),
        )->response();
    }
}
