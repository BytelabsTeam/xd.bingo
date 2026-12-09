<?php

namespace App\DTO\ChatReply;

readonly class PendingChatReply
{
    public function __construct(
        public int $sessionId,
        public int $replyToMessageId,
    ) {}

    /**
     * @return array{session_id: int, reply_to_message_id: int}
     */
    public function toArray(): array
    {
        return [
            'session_id' => $this->sessionId,
            'reply_to_message_id' => $this->replyToMessageId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $sessionId = (int) ($data['session_id'] ?? 0);
        $replyToMessageId = (int) ($data['reply_to_message_id'] ?? 0);

        if ($sessionId <= 0 || $replyToMessageId <= 0) {
            return null;
        }

        return new self($sessionId, $replyToMessageId);
    }
}
