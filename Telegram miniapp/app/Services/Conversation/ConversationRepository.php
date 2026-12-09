<?php

namespace App\Services\Conversation;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Conversation\ConversationContext;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;

class ConversationRepository implements ConversationRepositoryInterface
{
    public function findByExternalUserId(string $externalUserId): ?TelegramConversation
    {
        return TelegramConversation::query()
            ->where('external_user_id', $externalUserId)
            ->first();
    }

    public function firstOrCreate(string $externalUserId): TelegramConversation
    {
        return TelegramConversation::query()->firstOrCreate(
            ['external_user_id' => $externalUserId],
            [
                'state' => ConversationState::MainMenu->value,
                'context' => [],
            ],
        );
    }

    public function rememberUpdateId(TelegramConversation $conversation, int $updateId): bool
    {
        if ($conversation->last_update_id !== null && $updateId <= $conversation->last_update_id) {
            return false;
        }

        $conversation->last_update_id = $updateId;
        $conversation->save();

        return true;
    }

    public function updateState(
        TelegramConversation $conversation,
        ConversationState $state,
        ?ConversationContext $context = null,
        ?int $coreUserId = null,
    ): TelegramConversation {
        $conversation->state = $state->value;

        if ($context !== null) {
            $conversation->context = $context->toArray();
        }

        if ($coreUserId !== null) {
            $conversation->core_user_id = $coreUserId;
        }

        $conversation->save();

        return $conversation->fresh();
    }
}
