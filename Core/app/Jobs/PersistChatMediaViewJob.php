<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Chat\ChatMediaViewService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PersistChatMediaViewJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly int $messageId,
        public readonly string $action,
        public readonly ?int $elapsedMs = null,
    ) {
        $this->onQueue(ActionQueue::ChatColdSideEffects->value);
    }

    public function handle(ChatMediaViewService $mediaViews): void
    {
        $user = User::query()->find($this->userId);
        $message = ChatMessage::query()->find($this->messageId);

        if (! $user || ! $message) {
            return;
        }

        try {
            if ($this->action === 'open') {
                $mediaViews->openView($user, $message, broadcast: false);

                return;
            }

            if ($this->action === 'close') {
                $mediaViews->closeView($user, $message, $this->elapsedMs, broadcast: false);
            }
        } catch (\Throwable) {
            return;
        }
    }
}
