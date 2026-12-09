<?php

namespace App\Contracts\Conversation;

use App\DTO\Conversation\ConversationContext;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;

interface ConversationRepositoryInterface
{
    public function findByExternalUserId(string $externalUserId): ?TelegramConversation;

    public function firstOrCreate(string $externalUserId): TelegramConversation;

    public function rememberUpdateId(TelegramConversation $conversation, int $updateId): bool;

    public function updateState(
        TelegramConversation $conversation,
        ConversationState $state,
        ?ConversationContext $context = null,
        ?int $coreUserId = null,
    ): TelegramConversation;
}
