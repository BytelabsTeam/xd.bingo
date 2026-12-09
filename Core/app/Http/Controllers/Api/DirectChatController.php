<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DirectChatSendMessageRequest;
use App\Models\ChatSession;
use App\Services\DirectChat\DirectChatGateService;
use App\Services\DirectChat\DirectChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectChatController extends Controller
{
    public function __construct(
        private readonly DirectChatService $directChat,
        private readonly DirectChatGateService $gate,
    ) {}

    public function sendMessage(DirectChatSendMessageRequest $request): JsonResponse
    {
        return response()->json(
            $this->directChat->sendMessage($request->user(), $request->toDto()),
            202
        );
    }

    public function accept(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json(
            $this->gate->accept($request->user(), $session),
        );
    }

    public function reject(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json(
            $this->gate->reject($request->user(), $session),
        );
    }
}
