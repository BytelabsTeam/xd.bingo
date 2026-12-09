<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessageDeliveryChannelInterface;
use App\DTO\Integration\IntegrationDeliveryResult;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;

class ChatMessageDeliveryService
{
    public function __construct(
        private readonly MessageDeliveryChannelInterface $delivery,
    ) {}

    public function deliver(int $messageId): IntegrationDeliveryResult
    {
        $message = ChatMessage::query()->with('sender')->find($messageId);

        if (! $message) {
            return IntegrationDeliveryResult::skipped();
        }

        $session = ChatSession::query()
            ->with(['memberOne', 'memberTwo'])
            ->find($message->session_id);

        if (! $session) {
            return IntegrationDeliveryResult::skipped();
        }

        $recipientId = $session->member_one_id === $message->sender_id
            ? $session->member_two_id
            : $session->member_one_id;

        if ($recipientId === null) {
            return IntegrationDeliveryResult::skipped();
        }

        $recipient = $session->member_one_id === $recipientId
            ? $session->memberOne
            : $session->memberTwo;

        if (! $recipient) {
            $recipient = User::query()->find($recipientId);
        }

        if (! $recipient) {
            return IntegrationDeliveryResult::skipped();
        }

        return $this->deliverToRecipient($recipient, $message, $session);
    }

    public function deliverToRecipient(
        User $recipient,
        ChatMessage $message,
        ChatSession $session,
    ): IntegrationDeliveryResult {
        return $this->delivery->deliver($recipient, $message, $session);
    }
}
