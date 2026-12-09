<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMessageReadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PersistChatReadJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly int $sessionId,
        public readonly int $lastReadMessageId,
    ) {
        $this->onQueue(ActionQueue::ChatColdSideEffects->value);
    }

    public function handle(ChatMessageReadService $reads): void
    {
        $user = User::query()->find($this->userId);
        $session = ChatSession::query()->find($this->sessionId);

        if (! $user || ! $session) {
            return;
        }

        try {
            $reads->markRead($user, $session, $this->lastReadMessageId, broadcast: false);
        } catch (\Throwable) {
            return;
        }
    }
}
