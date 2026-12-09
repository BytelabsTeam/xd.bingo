<?php

namespace App\Services\Chat;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\Chat\MessagePayload;
use App\DTO\Chat\ShareProfileData;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatInboxItemResource;
use App\Http\Resources\ChatMessageAcceptedResource;
use App\Http\Resources\ChatMessageListResource;
use App\Http\Resources\ChatMessageResource;
use App\Http\Resources\ChatSessionResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\ReadModels\RedisReadModelStore;
use App\Services\Support\SupportAgentRegistry;
use App\Support\ApiErrorCode;
use App\Support\DatabaseDeadlockRetry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChatService
{
    public function __construct(
        private readonly RedisReadModelStore $readModels,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ChatInboxService $inbox,
        private readonly NahsenasMetrics $metrics,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly ChatInboxListPresenter $inboxListPresenter,
        private readonly ChatReactionSummaryBuilder $reactionSummary,
        private readonly ChatMediaViewService $mediaViews,
        private readonly ChatSessionAccessGuard $accessGuard,
        private readonly SupportAgentRegistry $supportAgents,
        private readonly ChatSessionContextCache $sessionContext,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function getActive(User $user): ?ChatSessionResource
    {
        $sessionId = $this->readModels->getRecentSessionId($user->id);

        $session = $sessionId
            ? ChatSession::query()->with(['memberOne', 'memberTwo'])->find($sessionId)
            : null;

        if ($session && ! $this->userCanAccessSession($user, $session)) {
            $session = null;
        }

        if (! $session) {
            $inboxRow = MemberChatInbox::query()
                ->where('user_id', $user->id)
                ->whereNotNull('last_message_at')
                ->orderByDesc('last_message_at')
                ->first();

            $session = $inboxRow
                ? ChatSession::query()
                    ->with(['memberOne', 'memberTwo'])
                    ->find($inboxRow->session_id)
                : null;

            if ($session) {
                $this->readModels->setRecentSessionId($user->id, $session->id);
            }
        }

        return $session ? new ChatSessionResource($session, $user) : null;
    }

    public function getSession(User $user, ChatSession $session): ChatSessionResource
    {
        $this->assertCanAccessSession($user, $session);

        return new ChatSessionResource(
            $session->load(['memberOne', 'memberTwo']),
            $user,
        );
    }

    public function requireSession(int $sessionId): ChatSession
    {
        $session = $this->sessionContext->get($sessionId);

        if ($session === null) {
            $session = ChatSession::query()
                ->with(['memberOne', 'memberTwo'])
                ->find($sessionId);

            if ($session !== null) {
                $this->sessionContext->put($session);
            }
        }

        if ($session === null) {
            throw new BusinessRuleException(
                'You cannot send messages in this conversation right now.',
                ApiErrorCode::ChatCannotSend,
            );
        }

        return $session;
    }

    /**
     * @return AnonymousResourceCollection|array<string, mixed>
     */
    public function listSessions(User $user, int $perPage = 30, ?int $page = null): AnonymousResourceCollection|array
    {
        $page ??= max(1, (int) request()->query('page', 1));

        if ($page === 1) {
            $cached = $this->inboxListCache->get($user->id, $perPage);
            if ($cached !== null) {
                return $cached;
            }
        }

        $paginator = $this->inbox->listForUser($user, $perPage, $page);
        $collection = $this->inboxListPresenter->present($paginator, $user);
        $payload = $collection->response()->getData(true);

        if ($page === 1) {
            $this->inboxListCache->put($user->id, $perPage, $payload);
        }

        return $collection;
    }

    public function pinSession(User $user, ChatSession $session): ChatInboxItemResource
    {
        $this->assertCanAccessSession($user, $session);
        $this->inboxListCache->invalidateForUser($user->id);

        return new ChatInboxItemResource($this->inbox->pin($user, $session));
    }

    public function unpinSession(User $user, ChatSession $session): ChatInboxItemResource
    {
        $this->assertCanAccessSession($user, $session);
        $this->inboxListCache->invalidateForUser($user->id);

        return new ChatInboxItemResource($this->inbox->unpin($user, $session));
    }

    public function muteSession(User $user, ChatSession $session): ChatInboxItemResource
    {
        $this->assertCanAccessSession($user, $session);
        $this->inboxListCache->invalidateForUser($user->id);

        return new ChatInboxItemResource($this->inbox->mute($user, $session));
    }

    public function unmuteSession(User $user, ChatSession $session): ChatInboxItemResource
    {
        $this->assertCanAccessSession($user, $session);
        $this->inboxListCache->invalidateForUser($user->id);

        return new ChatInboxItemResource($this->inbox->unmute($user, $session));
    }

    public function shareProfile(User $user, ShareProfileData $data): ChatMessageResource
    {
        $session = ChatSession::query()->findOrFail($data->sessionId);

        if (! $session->includesUser($user) || $session->status !== ChatSessionStatus::Active) {
            throw new BusinessRuleException(
                'You cannot share your profile in this conversation.',
                ApiErrorCode::ChatCannotShareProfile,
            );
        }

        if ($session->product_line !== ChatProductLine::RandomMatch) {
            throw new BusinessRuleException(
                'Profile sharing is only available in random match chats.',
                ApiErrorCode::ChatProfileShareRandomOnly,
            );
        }

        $message = DB::transaction(function () use ($user, $session): ChatMessage {
            if ($session->member_one_id === $user->id) {
                $session->member_one_revealed = true;
            } else {
                $session->member_two_revealed = true;
            }
            $session->save();

            $message = ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $user->id,
                'content_type' => MessageContentType::System,
                'body' => 'Profile shared',
                'system_event' => 'ProfileShared',
                'created_at' => now(),
            ]);

            $session->update(['last_message_at' => now()]);

            return $message;
        });

        $this->messageDelivery->deliver($message->id);

        $session = $session->fresh(['memberOne', 'memberTwo']);
        $this->inbox->upsertForSession($session, $message);
        $this->inbox->refreshVisibilityForSession($session);

        return $this->messageResourceFor(
            $user,
            $session,
            $message->load(['replyTo', 'reactions']),
        );
    }

    /**
     * @return AnonymousResourceCollection|Collection<int, ChatMessageListResource>|array<string, mixed>
     */
    public function listMessages(
        ChatSession $session,
        User $user,
        int $perPage = 30,
        ?int $afterId = null,
        ?int $beforeId = null,
        int $page = 1,
    ): AnonymousResourceCollection|Collection|array {
        $this->primaryFaceGate->assertReady($user);
        $this->assertCanAccessSession($user, $session);

        $inbox = MemberChatInbox::withTrashed()
            ->where('user_id', $user->id)
            ->where('session_id', $session->id)
            ->first();

        if ($afterId === null && $beforeId === null && $page === 1) {
            $cached = $this->messageListCache->get($session->id, $user->id);
            if ($cached !== null) {
                return $cached;
            }
        }

        $query = ChatMessage::query()
            ->where('session_id', $session->id)
            ->with(['replyTo']);

        $historyCutoff = $inbox?->history_cleared_before_message_id;
        if ($historyCutoff !== null) {
            $query->where('id', '>', (int) $historyCutoff);
        }

        if ($afterId !== null) {
            $messages = $query
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit($perPage)
                ->get();

            return $this->wrapMessageResources($messages, $inbox, $user);
        }

        if ($beforeId !== null) {
            $messages = $query
                ->where('id', '<', $beforeId)
                ->orderByDesc('id')
                ->limit($perPage)
                ->get();

            return $this->wrapMessageResources($messages, $inbox, $user);
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $messages = collect($paginator->items());
        $reactionsByMessageId = $this->reactionSummary->buildForMessages($messages->pluck('id'), $user->id);
        $mediaStatesByMessageId = $this->mediaViews->resolveMediaStatesForMessages($user, $messages);

        $collection = ChatMessageListResource::collection(
            $paginator->through(
                fn (ChatMessage $message): ChatMessageListResource => new ChatMessageListResource(
                    $message,
                    $inbox,
                    $user,
                    $reactionsByMessageId,
                    $mediaStatesByMessageId,
                ),
            ),
        );

        if ($page === 1) {
            $payload = $collection->response()->getData(true);
            $this->messageListCache->put($session->id, $user->id, $payload);
        }

        return $collection;
    }

    public function sendMessage(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        bool $allowPendingDirectChatInitiator = false,
    ): ChatMessageAcceptedResource {
        return app(ChatOutboundPipeline::class)->acceptOutboundMessage(
            $sender,
            $session,
            $payload,
            $allowPendingDirectChatInitiator,
        );
    }

    public function persistOutboundMessage(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        ?ChatMessage $replyTo,
    ): ChatMessage {
        return DatabaseDeadlockRetry::run(
            fn (): ChatMessage => $this->persistOutboundMessageInTransaction($sender, $session, $payload, $replyTo),
        );
    }

    public function resolveReplyTargetOrNull(ChatSession $session, ?int $replyToMessageId): ?ChatMessage
    {
        if ($replyToMessageId === null) {
            return null;
        }

        $parent = ChatMessage::query()->find($replyToMessageId);

        if (
            ! $parent
            || $parent->session_id !== $session->id
            || $parent->content_type === MessageContentType::System
        ) {
            return null;
        }

        return $parent;
    }

    public function isReplyParentPending(
        ChatSession $session,
        MessagePayload $payload,
        ChatClientMessageIdempotencyStore $idempotency,
    ): bool {
        $clientId = $payload->replyToClientMessageId;

        if ($clientId === null || $clientId === '') {
            return false;
        }

        if ($payload->replyToMessageId !== null && $payload->replyToMessageId > 0) {
            return false;
        }

        return $idempotency->isPending($session->id, $clientId);
    }

    public function resolveReplyTargetForOutbound(
        ChatSession $session,
        MessagePayload $payload,
        ChatClientMessageIdempotencyStore $idempotency,
    ): ?ChatMessage {
        if ($payload->replyToMessageId !== null && $payload->replyToMessageId > 0) {
            return $this->resolveReplyTargetOrNull($session, $payload->replyToMessageId);
        }

        $clientId = $payload->replyToClientMessageId;
        if ($clientId === null || $clientId === '') {
            return null;
        }

        $messageId = $idempotency->getMessageId($session->id, $clientId);
        if ($messageId === null) {
            return null;
        }

        return $this->resolveReplyTargetOrNull($session, $messageId);
    }

    public function messageResourceFor(
        User $user,
        ChatSession $session,
        ChatMessage $message,
        ?string $clientMessageId = null,
        ?MemberChatInbox $inbox = null,
    ): ChatMessageResource {
        $inbox ??= MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $session->id)
            ->first();

        return new ChatMessageResource($message, $inbox, $user, $clientMessageId, session: $session);
    }

    /**
     * @param  Collection<int, ChatMessage>  $messages
     * @return Collection<int, ChatMessageListResource>
     */
    private function wrapMessageResources(Collection $messages, ?MemberChatInbox $inbox, User $user): Collection
    {
        $reactionsByMessageId = $this->reactionSummary->buildForMessages($messages->pluck('id'), $user->id);
        $mediaStatesByMessageId = $this->mediaViews->resolveMediaStatesForMessages($user, $messages);

        return $messages->map(
            fn (ChatMessage $message): ChatMessageListResource => new ChatMessageListResource(
                $message,
                $inbox,
                $user,
                $reactionsByMessageId,
                $mediaStatesByMessageId,
            ),
        );
    }

    private function assertCanAccessSession(User $user, ChatSession $session): void
    {
        if ($this->userCanAccessSession($user, $session)) {
            return;
        }

        throw new BusinessRuleException(
            'You are not part of this conversation.',
            ApiErrorCode::ChatNotParticipant,
        );
    }

    private function userCanAccessSession(User $user, ChatSession $session): bool
    {
        return $this->accessGuard->userCanAccessSession($user, $session);
    }

    private function assertCanSendInSupportSession(User $sender, ChatSession $session): void
    {
        if ($session->member_one_id === $sender->id) {
            return;
        }

        if ($this->supportAgents->isSupportAgent($sender)) {
            return;
        }

        throw new BusinessRuleException(
            'You cannot send messages in this conversation right now.',
            ApiErrorCode::ChatCannotSend,
        );
    }

    private function persistOutboundMessageInTransaction(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        ?ChatMessage $replyTo,
    ): ChatMessage {
        return DB::transaction(function () use ($sender, $session, $payload, $replyTo): ChatMessage {
            $lockedSession = ChatSession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSession->setRelation('memberOne', $session->memberOne);
            $lockedSession->setRelation('memberTwo', $session->memberTwo);

            $message = ChatMessage::query()->create([
                'session_id' => $lockedSession->id,
                'sender_id' => $sender->id,
                'client_message_id' => $payload->clientMessageId,
                'reply_to_message_id' => $replyTo?->id,
                'content_type' => $payload->contentType,
                'body' => $payload->body,
                'media_ref' => $payload->mediaRef,
                'media_kind' => $payload->mediaKind,
                'media_view_mode' => $payload->mediaViewMode,
                'media_view_duration_seconds' => $payload->mediaViewDurationSeconds,
                'created_at' => now(),
            ]);

            $lockedSession->update(['last_message_at' => now()]);
            $this->sessionContext->forget($lockedSession->id);

            $session->last_message_at = $lockedSession->last_message_at;

            return $message;
        });
    }

    private function resolveReplyTarget(ChatSession $session, ?int $replyToMessageId): ?ChatMessage
    {
        $parent = $this->resolveReplyTargetOrNull($session, $replyToMessageId);

        if ($replyToMessageId !== null && $parent === null) {
            throw new BusinessRuleException(
                'The message you are replying to is not available.',
                ApiErrorCode::ChatInvalidReply,
            );
        }

        return $parent;
    }
}
