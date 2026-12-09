<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMessagePostPersistSideEffects;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessChatMessageColdSideEffectsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $sessionId,
        public readonly int $senderId,
    ) {
        $this->onQueue(ActionQueue::ChatColdSideEffects->value);
    }

    public function handle(ChatMessagePostPersistSideEffects $sideEffects): void
    {
        $message = ChatMessage::query()->find($this->messageId);
        $session = ChatSession::query()->with(['memberOne', 'memberTwo'])->find($this->sessionId);
        $sender = User::query()->find($this->senderId);

        if (! $message || ! $session || ! $sender) {
            return;
        }

        $sideEffects->run($session, $message, $sender);
    }
}
