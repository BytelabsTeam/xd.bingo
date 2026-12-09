<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Enums\ChatReactionEmoji;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatMessageReactionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PersistChatReactionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly int $messageId,
        public readonly string $action,
        public readonly ?string $emoji = null,
    ) {
        $this->onQueue(ActionQueue::ChatColdSideEffects->value);
    }

    public function handle(ChatMessageReactionService $reactions): void
    {
        $user = User::query()->find($this->userId);
        $message = ChatMessage::query()->find($this->messageId);

        if (! $user || ! $message) {
            return;
        }

        try {
            if ($this->action === 'set' && $this->emoji !== null) {
                $emoji = ChatReactionEmoji::tryFrom($this->emoji);
                if ($emoji === null) {
                    return;
                }

                $reactions->setReaction($user, $message, $emoji, broadcast: false);

                return;
            }

            if ($this->action === 'remove') {
                $reactions->removeReaction($user, $message, broadcast: false);
            }
        } catch (\Throwable) {
            return;
        }
    }
}
