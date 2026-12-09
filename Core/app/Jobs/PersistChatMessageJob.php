<?php

namespace App\Jobs;

use App\DTO\Chat\MessagePayload;
use App\Enums\ActionQueue;
use App\Services\Chat\ChatOutboundPersistService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PersistChatMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $sessionId,
        public readonly int $senderId,
        public readonly MessagePayload $payload,
        public readonly float $acceptedAt,
        public readonly int $replyParentRetryAttempt = 0,
    ) {
        $this->onQueue(ActionQueue::ChatColdSideEffects->value);
    }

    public function handle(ChatOutboundPersistService $persist): void
    {
        $result = $persist->persist(
            $this->sessionId,
            $this->senderId,
            $this->payload,
            $this->acceptedAt,
            $this->replyParentRetryAttempt,
        );

        if ($result === 'reply_parent_pending') {
            self::dispatch(
                $this->sessionId,
                $this->senderId,
                $this->payload,
                $this->acceptedAt,
                $this->replyParentRetryAttempt + 1,
            )->delay(now()->addSeconds(2));
        }
    }
}
