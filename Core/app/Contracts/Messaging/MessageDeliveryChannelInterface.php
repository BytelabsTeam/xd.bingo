<?php

namespace App\Contracts\Messaging;

use App\DTO\Integration\IntegrationDeliveryResult;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;

interface MessageDeliveryChannelInterface
{
    public function deliver(User $recipient, ChatMessage $message, ?ChatSession $session = null): IntegrationDeliveryResult;
}
