<?php

namespace App\Services\AnonymousLink;

use App\DTO\AnonymousLink\AnonymousLinkReplyData;
use App\DTO\AnonymousLink\AnonymousLinkSendData;
use App\Enums\AnonymousSenderType;
use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Enums\ProductFeature;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\AnonymousLinkMessageResource;
use App\Http\Resources\AnonymousLinkSessionResource;
use App\Http\Resources\AnonymousLinkTargetResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Profile\ProfileService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class AnonymousLinkService
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly IntegrationEventDispatcher $events,
        private readonly ChatInboxService $inbox,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function getMyLink(User $user, bool $regenerate = false): array
    {
        $slug = $regenerate
            ? $this->profiles->regenerateAnonymousLinkSlug($user)
            : $this->profiles->ensureAnonymousLinkSlug($user);

        return [
            'slug' => $slug,
            'url' => url('/l/'.$slug),
        ];
    }

    public function resolveTarget(string $slug): AnonymousLinkTargetResource
    {
        $owner = User::query()->where('anonymous_link_slug', $slug)->firstOrFail();

        return new AnonymousLinkTargetResource($owner);
    }

    public function send(?User $sender, AnonymousLinkSendData $data): array
    {
        $recipient = User::query()->where('anonymous_link_slug', $data->slug)->firstOrFail();

        if ($sender && (int) $sender->id === (int) $recipient->id) {
            throw new BusinessRuleException(
                'You cannot message yourself.',
                ApiErrorCode::AnonymousLinkSelfMessage,
            );
        }

        $guestToken = $data->guestSenderToken ?? ($sender ? null : Str::random(32));
        $this->assertNotBlockedForSend($recipient, $sender, $guestToken);

        $existing = $this->findExistingSession($recipient, $sender, $guestToken);
        if ($existing === null && $sender !== null) {
            $this->featureGate->assertFeature($sender, ProductFeature::AnonymousLink);
        }

        $session = $existing ?? $this->createSession($recipient, $sender, $guestToken);
        $alias = $session->anonymous_alias ?? $this->generateAlias();

        if (! $session->anonymous_alias) {
            $session->update(['anonymous_alias' => $alias]);
        }

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender?->id,
            'guest_sender_token' => $sender ? null : $guestToken,
            'content_type' => $data->contentType,
            'body' => $data->body,
            'media_ref' => $data->mediaRef,
            'anonymous_alias' => $alias,
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);

        $this->inbox->upsertForSession($session->fresh(), $message);

        $this->events->dispatchToAllLinkedPlatforms(MemberEventType::AnonymousMessageReceived, $recipient, [
            'session_id' => $session->id,
            'message_id' => $message->id,
        ]);

        return [
            'session' => new AnonymousLinkSessionResource($session),
            'message' => new AnonymousLinkMessageResource($message),
            'guest_sender_token' => $sender ? null : $guestToken,
        ];
    }

    public function listInbox(User $recipient): AnonymousResourceCollection
    {
        $sessions = ChatSession::query()
            ->anonymousInbox($recipient->id)
            ->orderByDesc('last_message_at')
            ->get();

        return AnonymousLinkSessionResource::collection($sessions);
    }

    public function listOutbox(User $sender): AnonymousResourceCollection
    {
        $sessions = ChatSession::query()
            ->anonymousLink()
            ->where('member_two_id', $sender->id)
            ->orderByDesc('last_message_at')
            ->get();

        return AnonymousLinkSessionResource::collection($sessions);
    }

    public function getThread(User $actor, ChatSession $session, ?string $guestToken = null): AnonymousLinkSessionResource
    {
        $this->assertThreadAccess($actor, $session, $guestToken);

        return new AnonymousLinkSessionResource($session->load('messages'));
    }

    public function viewMessage(User $recipient, ChatMessage $message): AnonymousLinkMessageResource
    {
        $session = $message->session;
        if ($session->recipient_id !== $recipient->id) {
            throw new BusinessRuleException(
                'You do not have access to this message.',
                ApiErrorCode::AnonymousLinkNotAllowed,
            );
        }

        if ($message->seen_at === null) {
            $message->update(['seen_at' => now()]);
        }

        return new AnonymousLinkMessageResource($message->fresh());
    }

    public function reply(?User $sender, ChatSession $session, AnonymousLinkReplyData $data, ?string $guestToken = null): AnonymousLinkMessageResource
    {
        $this->assertThreadAccess($sender, $session, $guestToken);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender?->id,
            'guest_sender_token' => $sender ? null : $guestToken,
            'content_type' => $data->contentType,
            'body' => $data->body,
            'media_ref' => $data->mediaRef,
            'anonymous_alias' => $session->anonymous_alias,
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);

        $this->inbox->upsertForSession($session->fresh(), $message);

        $recipient = User::query()->findOrFail($session->recipient_id);
        $this->events->dispatchToAllLinkedPlatforms(MemberEventType::AnonymousMessageReceived, $recipient, [
            'session_id' => $session->id,
            'message_id' => $message->id,
        ]);

        return new AnonymousLinkMessageResource($message);
    }

    public function like(User $recipient, ChatMessage $message): AnonymousLinkMessageResource
    {
        if ($message->session->recipient_id !== $recipient->id) {
            throw new BusinessRuleException(
                'You do not have access to this message.',
                ApiErrorCode::AnonymousLinkNotAllowed,
            );
        }

        $message->update(['liked_at' => now()]);

        return new AnonymousLinkMessageResource($message->fresh());
    }

    public function blockSender(User $recipient, ?int $blockedUserId, ?string $guestToken): void
    {
        if ($blockedUserId === null && $guestToken === null) {
            throw new BusinessRuleException(
                'Please specify who to block.',
                ApiErrorCode::AnonymousLinkBlockTargetRequired,
            );
        }

        MemberBlock::query()->firstOrCreate([
            'blocker_id' => $recipient->id,
            'blocked_user_id' => $blockedUserId,
            'blocked_guest_token' => $blockedUserId ? null : $guestToken,
            'scope' => BlockScope::AnonymousLink,
        ]);
    }

    public function listBlocked(User $recipient): AnonymousResourceCollection
    {
        $blocks = MemberBlock::query()
            ->where('blocker_id', $recipient->id)
            ->where('scope', BlockScope::AnonymousLink)
            ->orderByDesc('created_at')
            ->get();

        return \App\Http\Resources\AnonymousBlockResource::collection($blocks);
    }

    public function unblock(User $recipient, string $senderKey): void
    {
        $query = MemberBlock::query()
            ->where('blocker_id', $recipient->id)
            ->where('scope', BlockScope::AnonymousLink);

        if (is_numeric($senderKey)) {
            $query->where('blocked_user_id', (int) $senderKey);
        } else {
            $query->where('blocked_guest_token', $senderKey);
        }

        $query->delete();
    }

    private function findExistingSession(User $recipient, ?User $sender, ?string $guestToken): ?ChatSession
    {
        $query = ChatSession::query()
            ->anonymousLink()
            ->where('recipient_id', $recipient->id);

        if ($sender) {
            return (clone $query)->where('member_two_id', $sender->id)->first();
        }

        return (clone $query)->where('guest_sender_token', $guestToken)->first();
    }

    private function createSession(User $recipient, ?User $sender, ?string $guestToken): ChatSession
    {
        return ChatSession::query()->create([
            'product_line' => ChatProductLine::AnonymousLink,
            'status' => ChatSessionStatus::Active,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $sender?->id,
            'guest_sender_token' => $sender ? null : $guestToken,
            'anonymous_alias' => $this->generateAlias(),
            'started_at' => now(),
        ]);
    }

    private function findOrCreateSession(User $recipient, ?User $sender, ?string $guestToken): ChatSession
    {
        return $this->findExistingSession($recipient, $sender, $guestToken)
            ?? $this->createSession($recipient, $sender, $guestToken);
    }

    private function assertNotBlockedForSend(User $recipient, ?User $sender, ?string $guestToken): void
    {
        $blocked = MemberBlock::query()
            ->where('blocker_id', $recipient->id)
            ->where('scope', BlockScope::AnonymousLink)
            ->where(function ($q) use ($sender, $guestToken): void {
                if ($sender) {
                    $q->orWhere('blocked_user_id', $sender->id);
                }
                if ($guestToken) {
                    $q->orWhere('blocked_guest_token', $guestToken);
                }
            })
            ->exists();

        if ($blocked) {
            throw new BusinessRuleException(
                'You cannot send messages to this person.',
                ApiErrorCode::AnonymousLinkSenderBlocked,
            );
        }
    }

    private function assertThreadAccess(?User $actor, ChatSession $session, ?string $guestToken): void
    {
        if (! $session->isAnonymousLink()) {
            throw new BusinessRuleException(
                'This anonymous conversation could not be found.',
                ApiErrorCode::AnonymousLinkInvalidThread,
            );
        }

        if ($actor) {
            if ($session->recipient_id === $actor->id || $session->member_two_id === $actor->id) {
                return;
            }
        }

        if ($guestToken && $session->guest_sender_token === $guestToken) {
            return;
        }

        throw new BusinessRuleException(
            'You do not have access to this conversation.',
            ApiErrorCode::AnonymousLinkNoAccess,
        );
    }

    private function generateAlias(): string
    {
        return 'Anonymous-'.strtoupper(Str::random(4));
    }
}
