<?php

namespace App\Services\Conversation;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Integration\IntegrationMemberSyncData;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UpdatePreprocessor
{
    private const ACTIVE_PLATFORM_TTL_SECONDS = 600;

    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly AccountClientInterface $account,
    ) {}

    public function prepare(TelegramUpdateData $update): ?TelegramConversation
    {
        $conversation = $this->conversations->firstOrCreate($update->externalUserId);

        if (! $this->conversations->rememberUpdateId($conversation, $update->updateId)) {
            return null;
        }

        $coreUserId = $this->syncMember($conversation, $update);
        $this->touchActivePlatform($update->externalUserId);

        if ($update->startPayload !== null && $update->startPayload !== '') {
            $this->conversations->updateState(
                $conversation->fresh(),
                ConversationState::AnonymousLinkMenu,
                $conversation->contextDto()->with('start_payload', $update->startPayload),
                $coreUserId,
            );
            $conversation = $conversation->fresh();
        }

        return $conversation;
    }

    private function syncMember(TelegramConversation $conversation, TelegramUpdateData $update): ?int
    {
        $sync = $update->from !== null
            ? IntegrationMemberSyncData::fromTelegramUser($update->from)
            : null;

        try {
            $member = $this->account->me($update->externalUserId, $sync);
        } catch (\Throwable $e) {
            Log::warning('telegram_member_sync_failed', [
                'external_user_id' => $update->externalUserId,
                'message' => $e->getMessage(),
            ]);

            return $conversation->core_user_id;
        }

        $coreUserId = (int) ($member['id'] ?? 0);

        if ($coreUserId > 0 && $conversation->core_user_id !== $coreUserId) {
            $conversation->core_user_id = $coreUserId;
            $conversation->save();
        }

        return $coreUserId > 0 ? $coreUserId : $conversation->core_user_id;
    }

    private function touchActivePlatform(string $externalUserId): void
    {
        $cacheKey = "telegram:active_platform:{$externalUserId}";

        if (Cache::has($cacheKey)) {
            return;
        }

        try {
            $this->account->setActivePlatform($externalUserId);
            Cache::put($cacheKey, true, self::ACTIVE_PLATFORM_TTL_SECONDS);
        } catch (\Throwable $e) {
            Log::warning('telegram_active_platform_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
