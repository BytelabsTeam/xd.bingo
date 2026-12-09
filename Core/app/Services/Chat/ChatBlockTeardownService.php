<?php

namespace App\Services\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProductSettingKey;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Ends shared non-Support chats when a Global block is applied, and notifies
 * the partner with a Blocked system message. Idempotent with Unmatch: already
 * Ended / unmatched sessions are skipped (no duplicate Blocked line).
 */
class ChatBlockTeardownService
{
    public function __construct(
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ChatSessionContextCache $sessionContextCache,
        private readonly ProductSettingsService $settings,
    ) {}

    public function endSharedSessions(User $actor, User $blocked): void
    {
        $blockedAt = now();
        $endedSessions = [];

        DB::transaction(function () use ($actor, $blocked, $blockedAt, &$endedSessions): void {
            $shared = $this->sharedSessionsBetween((int) $actor->id, (int) $blocked->id);

            foreach ($shared as $sharedSession) {
                if ($sharedSession->status === ChatSessionStatus::Ended) {
                    continue;
                }

                $meta = is_array($sharedSession->metadata) ? $sharedSession->metadata : [];
                if (($meta['unmatched_at'] ?? null) !== null) {
                    continue;
                }

                $meta['blocked_at'] = $blockedAt->toIso8601String();
                $meta['blocked_by'] = $actor->id;

                $sharedSession->forceFill([
                    'status' => ChatSessionStatus::Ended,
                    'ended_at' => $blockedAt,
                    'metadata' => $meta,
                ])->save();

                $endedSessions[] = $sharedSession;
            }
        });

        foreach ($endedSessions as $ended) {
            $this->sessionContextCache->forget((int) $ended->id);
            $this->postBlockedSystemMessage($ended->fresh() ?? $ended, $blockedAt);
        }
    }

    /**
     * @return list<ChatSession>
     */
    private function sharedSessionsBetween(int $userAId, int $userBId): array
    {
        return ChatSession::query()
            ->where('product_line', '!=', ChatProductLine::Support)
            ->where(function ($q) use ($userAId, $userBId): void {
                $q->where(function ($pair) use ($userAId, $userBId): void {
                    $pair->where('member_one_id', $userAId)->where('member_two_id', $userBId);
                })->orWhere(function ($pair) use ($userAId, $userBId): void {
                    $pair->where('member_one_id', $userBId)->where('member_two_id', $userAId);
                })->orWhere(function ($pair) use ($userAId, $userBId): void {
                    $pair->where('initiator_id', $userAId)->where('recipient_id', $userBId);
                })->orWhere(function ($pair) use ($userAId, $userBId): void {
                    $pair->where('initiator_id', $userBId)->where('recipient_id', $userAId);
                });
            })
            ->get()
            ->all();
    }

    private function postBlockedSystemMessage(ChatSession $session, \DateTimeInterface $blockedAt): void
    {
        $bodyFa = (string) $this->settings->get(
            ProductSettingKey::BlockSystemMessageFa,
            'طرف مقابل شما را مسدود کرده است',
        );
        $bodyEn = (string) $this->settings->get(
            ProductSettingKey::BlockSystemMessageEn,
            'The other person blocked you',
        );

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => $bodyFa,
            'system_event' => 'Blocked',
            'metadata' => [
                'body_fa' => $bodyFa,
                'body_en' => $bodyEn,
                'blocked' => true,
            ],
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);
        $this->messageDelivery->deliver($message->id);
        $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']), $message);
    }
}
