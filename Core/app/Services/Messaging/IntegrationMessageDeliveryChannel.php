<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessageDeliveryChannelInterface;
use App\DTO\Integration\IntegrationDeliveryResult;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;

class IntegrationMessageDeliveryChannel implements MessageDeliveryChannelInterface
{
    public function __construct(
        private readonly IntegrationEventDispatcher $dispatcher,
    ) {}

    public function deliver(User $recipient, ChatMessage $message, ?ChatSession $session = null): IntegrationDeliveryResult
    {
        $session ??= ChatSession::query()->find($message->session_id);

        return $this->dispatcher->dispatchChatMessage($recipient, $message, [
            'product_line' => $session?->product_line?->value,
        ]);
    }
}
