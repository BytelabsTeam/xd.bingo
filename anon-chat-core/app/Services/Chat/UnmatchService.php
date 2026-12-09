<?php

namespace App\Services\Chat;

use App\DTO\Safety\BlockMemberData;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Safety\SafetyService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class UnmatchService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatSessionDeleteService $sessionDeletes,
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly SafetyService $safety,
        private readonly ProductSettingsService $settings,
    ) {}

    /**
     * Permanently end all shared chats with the partner, block them, soft-delete
     * the actor's inboxes, and leave a system message for the partner on the
     * triggering session.
     *
     * @return array{
     *     session_id: int,
     *     partner_user_id: int,
     *     ended_session_ids: list<int>,
     *     unmatched_at: string
     * }
     */
    public function unmatch(User $actor, ChatSession $session): array
    {
        $this->access->assertCanAccessSession($actor, $session);

        if ($session->isSupport()) {
            throw new BusinessRuleException(
                'You cannot unmatch a support conversation.',
                ApiErrorCode::ChatCannotUnmatch,
            );
        }

        $partner = $this->resolvePartner($actor, $session);
        if ($partner === null) {
            throw new BusinessRuleException(
                'You cannot unmatch this conversation.',
                ApiErrorCode::ChatCannotUnmatch,
            );
        }

        $metadata = is_array($session->metadata) ? $session->metadata : [];
        if (($metadata['unmatched_at'] ?? null) !== null) {
            throw new BusinessRuleException(
                'This conversation is already unmatched.',
                ApiErrorCode::ChatAlreadyUnmatched,
            );
        }

        $unmatchedAt = now();
        $endedSessionIds = [];

        DB::transaction(function () use ($actor, $partner, $session, $unmatchedAt, &$endedSessionIds): void {
            $shared = $this->sharedSessionsBetween($actor->id, $partner->id);

            $this->postUnmatchSystemMessage($session, $unmatchedAt);

            foreach ($shared as $sharedSession) {
                $meta = is_array($sharedSession->metadata) ? $sharedSession->metadata : [];
                $meta['unmatched_at'] = $unmatchedAt->toIso8601String();
                $meta['unmatched_by'] = $actor->id;

                $sharedSession->forceFill([
                    'status' => ChatSessionStatus::Ended,
                    'ended_at' => $unmatchedAt,
                    'metadata' => $meta,
                ])->save();

                $endedSessionIds[] = (int) $sharedSession->id;
            }
        });

        foreach ($endedSessionIds as $sessionId) {
            $ended = ChatSession::query()->find($sessionId);
            if ($ended === null) {
                continue;
            }

            try {
                $this->sessionDeletes->delete($actor, $ended, forBoth: false);
            } catch (BusinessRuleException $e) {
                if ($e->errorCode !== ApiErrorCode::ChatNoInboxEntry->value) {
                    throw $e;
                }
            }
        }

        $this->safety->block($actor, new BlockMemberData(blockedUserId: $partner->id));

        return [
            'session_id' => $session->id,
            'partner_user_id' => $partner->id,
            'ended_session_ids' => $endedSessionIds,
            'unmatched_at' => $unmatchedAt->toIso8601String(),
        ];
    }

    private function resolvePartner(User $actor, ChatSession $session): ?User
    {
        $partner = $session->partnerOf($actor);
        if ($partner !== null) {
            return $partner;
        }

        if ((int) $session->initiator_id === (int) $actor->id && $session->recipient_id) {
            return User::query()->find($session->recipient_id);
        }

        if ((int) $session->recipient_id === (int) $actor->id && $session->initiator_id) {
            return User::query()->find($session->initiator_id);
        }

        return null;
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

    private function postUnmatchSystemMessage(ChatSession $session, \DateTimeInterface $unmatchedAt): void
    {
        $bodyFa = (string) $this->settings->get(
            ProductSettingKey::UnmatchSystemMessageFa,
            'طرف مقابل شما را آن‌مچ کرده است',
        );
        $bodyEn = (string) $this->settings->get(
            ProductSettingKey::UnmatchSystemMessageEn,
            'The other person unmatched you',
        );

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => $bodyFa,
            'system_event' => 'Unmatched',
            'metadata' => [
                'body_fa' => $bodyFa,
                'body_en' => $bodyEn,
                'unmatched' => true,
            ],
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);
        $this->messageDelivery->deliver($message->id);
        $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']), $message);
    }
}
