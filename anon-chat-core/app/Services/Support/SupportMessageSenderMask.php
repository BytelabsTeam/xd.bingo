<?php

namespace App\Services\Support;

use App\Enums\ChatProductLine;
use App\Models\ChatSession;
use App\Models\User;

class SupportMessageSenderMask
{
    public function __construct(
        private readonly SupportAgentRegistry $agents,
    ) {}

    public function maskSenderIdForViewer(?User $viewer, ChatSession $session, ?int $senderId): ?int
    {
        if ($senderId === null || $session->product_line !== ChatProductLine::Support) {
            return $senderId;
        }

        if ($viewer !== null && $this->agents->isSupportAgent($viewer)) {
            return $senderId;
        }

        if ($this->agents->isSupportAgentId($senderId)) {
            return null;
        }

        return $senderId;
    }

    /** @param  array<string, mixed>  $payload */
    public function maskPayloadForMemberRecipient(array $payload, ChatSession $session, User $recipient): array
    {
        if ($session->product_line !== ChatProductLine::Support) {
            return $payload;
        }

        if ($this->agents->isSupportAgent($recipient)) {
            return $payload;
        }

        if (isset($payload['sender_id']) && $this->agents->isSupportAgentId((int) $payload['sender_id'])) {
            $payload['sender_id'] = null;
        }

        return $payload;
    }
}
