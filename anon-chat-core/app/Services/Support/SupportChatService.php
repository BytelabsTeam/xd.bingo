<?php

namespace App\Services\Support;

use App\DTO\Chat\MessagePayload;
use App\Http\Resources\ChatMessageAcceptedResource;
use App\Models\User;
use App\Services\Chat\ChatService;

class SupportChatService
{
    public function __construct(
        private readonly SupportSessionService $sessions,
        private readonly ChatService $chat,
    ) {}

    public function sendMessage(User $sender, MessagePayload $payload): ChatMessageAcceptedResource
    {
        $session = $this->sessions->requireSessionForMember($sender);

        return $this->chat->sendMessage($sender, $session, $payload);
    }

    public function sendMessageAsAgent(User $agent, int $sessionId, MessagePayload $payload): ChatMessageAcceptedResource
    {
        $session = \App\Models\ChatSession::query()->findOrFail($sessionId);

        return $this->chat->sendMessage($agent, $session, $payload);
    }
}
