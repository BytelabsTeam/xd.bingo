<?php

namespace App\Services\Realtime;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatReactionEmoji;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatMessageListResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMediaViewService;
use App\Services\Chat\ChatMessageDeleteService;
use App\Services\Chat\ChatMessageEditService;
use App\Services\Chat\ChatMessageReactionService;
use App\Services\Chat\ChatMessageReadService;
use App\Services\Chat\ChatOutboundPipeline;
use App\Services\Chat\ChatService;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Services\Chat\ChatSessionDeleteService;
use App\Services\Presence\UserPresenceService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Support\RealtimeChannel;
use App\Support\RealtimeClientEventName;
use Laravel\Reverb\Contracts\Connection;

class RealtimeClientEventHandler
{
    private const TYPING_DEBOUNCE_SECONDS = 3;

    private const FETCH_REQUEST_ID_MAX_LENGTH = 64;

    public function __construct(
        private readonly RealtimeConnectionRegistry $connections,
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatMessageReadService $reads,
        private readonly ChatMessageReactionService $reactions,
        private readonly ChatMessageDeleteService $deletes,
        private readonly ChatSessionDeleteService $sessionDeletes,
        private readonly ChatMessageEditService $edits,
        private readonly ChatMediaViewService $mediaViews,
        private readonly ChatOutboundPipeline $outbound,
        private readonly UserPresenceService $presence,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly ChatService $chat,
        private readonly RealtimeSocketResponder $socketResponder,
        private readonly RealtimeMemberRpcDispatcher $memberRpc,
        private readonly RealtimeBootstrapSliceHandler $bootstrapSlices,
    ) {}

    public function handle(Connection $connection, string $rawMessage): void
    {
        try {
            $payload = json_decode($rawMessage, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return;
        }

        $eventName = $payload['event'] ?? null;
        $channel = $payload['channel'] ?? null;

        if (! is_string($eventName)) {
            return;
        }

        $eventName = RealtimeClientEventName::normalize($eventName);

        if (! Str::startsWith($eventName, 'client-')) {
            return;
        }

        if (! is_string($channel)) {
            return;
        }

        $userId = $this->connections->resolveUserId($connection->id());
        if ($userId === null) {
            Log::warning('realtime.client_event.unauthenticated_connection', [
                'connection_id' => $connection->id(),
                'event' => $eventName,
                'channel' => $channel,
            ]);

            return;
        }

        $user = User::query()->find($userId);
        if (! $user) {
            return;
        }

        $subjectUserId = $this->parseUserId($channel);
        if ($subjectUserId !== null) {
            if ($subjectUserId !== $user->id) {
                return;
            }

            $data = $this->normalizeData($payload['data'] ?? null);

            match ($eventName) {
                'client-presence-heartbeat' => $this->handlePresenceHeartbeat($user),
                'client-fetch-inbox' => $this->handleFetchInbox($connection, $user, $data),
                'client-delete-chat' => $this->handleDeleteChat($user, $data),
                'client-member-rpc' => $this->memberRpc->dispatch($connection, $user, $data),
                'client-bootstrap-profile' => $this->bootstrapSlices->handle($connection, $user, 'profile', $data),
                'client-bootstrap-subscription' => $this->bootstrapSlices->handle($connection, $user, 'subscription', $data),
                'client-bootstrap-entitlements' => $this->bootstrapSlices->handle($connection, $user, 'entitlements', $data),
                'client-bootstrap-remaining_quotas' => $this->bootstrapSlices->handle($connection, $user, 'remaining_quotas', $data),
                'client-bootstrap-likes' => $this->bootstrapSlices->handle($connection, $user, 'likes', $data),
                'client-bootstrap-profile_views' => $this->bootstrapSlices->handle($connection, $user, 'profile_views', $data),
                'client-bootstrap-realtime' => $this->bootstrapSlices->handle($connection, $user, 'realtime', $data),
                default => null,
            };

            return;
        }

        $sessionId = $this->parseSessionId($channel);
        if ($sessionId === null) {
            return;
        }

        $data = $this->normalizeData($payload['data'] ?? null);

        if ($eventName === 'client-fetch-messages') {
            $session = ChatSession::query()->find($sessionId);
            if (! $session || ! $this->access->userCanAccessSession($user, $session)) {
                $this->failFetchOnUser($connection, $user, $data, 'forbidden', 'You are not part of this conversation.');

                return;
            }

            $this->handleFetchMessages($connection, $user, $session, $data);

            return;
        }

        if ($eventName === 'client-fetch-deleted-messages') {
            $session = ChatSession::query()->find($sessionId);
            if (! $session || ! $this->access->userCanAccessSession($user, $session)) {
                $this->failFetchOnUser($connection, $user, $data, 'forbidden', 'You are not part of this conversation.');

                return;
            }

            $this->handleFetchDeletedMessages($connection, $user, $session, $data);

            return;
        }

        if ($eventName === 'client-fetch-edited-messages') {
            $session = ChatSession::query()->find($sessionId);
            if (! $session || ! $this->access->userCanAccessSession($user, $session)) {
                $this->failFetchOnUser($connection, $user, $data, 'forbidden', 'You are not part of this conversation.');

                return;
            }

            $this->handleFetchEditedMessages($connection, $user, $session, $data);

            return;
        }

        $session = ChatSession::query()->find($sessionId);
        if (! $session || ! $this->access->userCanAccessSession($user, $session)) {
            return;
        }

        match ($eventName) {
            'client-send-message' => $this->handleSendMessage($user, $session, $data),
            'client-mark-read' => $this->handleMarkRead($user, $session, $data),
            'client-set-reaction' => $this->handleSetReaction($user, $session, $data),
            'client-remove-reaction' => $this->handleRemoveReaction($user, $session, $data),
            'client-delete-message' => $this->handleDeleteMessage($user, $session, $data),
            'client-edit-message' => $this->handleEditMessage($user, $session, $data),
            'client-open-media-view' => $this->handleOpenMediaView($user, $session, $data),
            'client-close-media-view' => $this->handleCloseMediaView($user, $session, $data),
            'client-typing' => $this->handleTyping($user, $session, $data),
            default => null,
        };
    }

    private function handlePresenceHeartbeat(User $user): void
    {
        $this->presence->heartbeat($user);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleFetchInbox(Connection $connection, User $user, array $data): void
    {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            $this->failFetch($connection, 'user', $user->id, $data, 'validation_failed', 'request_id is required.');

            return;
        }

        $page = max(1, (int) ($data['page'] ?? 1));
        $perPage = (int) ($data['per_page'] ?? 30);
        if ($perPage < 1 || $perPage > 100) {
            $this->failFetch($connection, 'user', $user->id, ['request_id' => $requestId], 'validation_failed', 'per_page must be between 1 and 100.');

            return;
        }

        $result = $this->chat->listSessions($user, $perPage, $page);
        $payload = $this->resourcePayloadToArray($result);
        $payload['request_id'] = $requestId;

        $this->replyFetch($connection, 'private-'.RealtimeChannel::user($user->id), 'ChatInboxFetched', $payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleDeleteChat(User $user, array $data): void
    {
        $sessionId = isset($data['session_id']) ? (int) $data['session_id'] : 0;
        if ($sessionId <= 0) {
            return;
        }

        $forBoth = filter_var($data['for_both'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $session = ChatSession::query()->find($sessionId);
        if (! $session || ! $this->access->userCanAccessSession($user, $session)) {
            return;
        }

        try {
            $this->sessionDeletes->delete($user, $session, $forBoth);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.delete_chat_failed', [
                'user_id' => $user->id,
                'session_id' => $sessionId,
                'for_both' => $forBoth,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleFetchMessages(Connection $connection, User $user, ChatSession $session, array $data): void
    {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            $this->failFetch($connection, 'session', $session->id, $data, 'validation_failed', 'request_id is required.');

            return;
        }

        $afterId = isset($data['after_id']) ? (int) $data['after_id'] : null;
        $beforeId = isset($data['before_id']) ? (int) $data['before_id'] : null;

        if ($afterId !== null && $afterId <= 0) {
            $afterId = null;
        }
        if ($beforeId !== null && $beforeId <= 0) {
            $beforeId = null;
        }

        if ($afterId !== null && $beforeId !== null) {
            $this->failFetch(
                $connection,
                'session',
                $session->id,
                ['request_id' => $requestId],
                'validation_failed',
                'after_id and before_id are mutually exclusive.',
            );

            return;
        }

        $perPage = (int) ($data['per_page'] ?? 30);
        if ($perPage < 1 || $perPage > 100) {
            $this->failFetch($connection, 'session', $session->id, ['request_id' => $requestId], 'validation_failed', 'per_page must be between 1 and 100.');

            return;
        }

        $page = max(1, (int) ($data['page'] ?? 1));

        try {
            $result = $this->chat->listMessages(
                $session,
                $user,
                $perPage,
                $afterId,
                $beforeId,
                $page,
            );
        } catch (BusinessRuleException $e) {
            $this->failFetch($connection, 'session', $session->id, ['request_id' => $requestId], 'forbidden', $e->getMessage());

            return;
        }

        $payload = $this->resourcePayloadToArray($result);
        $payload['request_id'] = $requestId;

        $this->replyFetch($connection, 'private-'.RealtimeChannel::session($session->id), 'ChatMessagesFetched', $payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleFetchDeletedMessages(Connection $connection, User $user, ChatSession $session, array $data): void
    {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            $this->failFetch($connection, 'session', $session->id, $data, 'validation_failed', 'request_id is required.');

            return;
        }

        $since = isset($data['since']) ? (int) $data['since'] : 0;
        if ($since < 0) {
            $this->failFetch(
                $connection,
                'session',
                $session->id,
                ['request_id' => $requestId],
                'validation_failed',
                'since must be a non-negative integer (unix ms).',
            );

            return;
        }

        try {
            $result = $this->deletes->fetchDeletedSince($user, $session, $since);
        } catch (BusinessRuleException $e) {
            $this->failFetch($connection, 'session', $session->id, ['request_id' => $requestId], 'forbidden', $e->getMessage());

            return;
        }

        $this->replyFetch($connection, 'private-'.RealtimeChannel::session($session->id), 'ChatMessagesDeletedFetched', [
            'request_id' => $requestId,
            'since' => $result['since'],
            'deletions' => $result['deletions'],
            'next_since' => $result['next_since'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleFetchEditedMessages(Connection $connection, User $user, ChatSession $session, array $data): void
    {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            $this->failFetch($connection, 'session', $session->id, $data, 'validation_failed', 'request_id is required.');

            return;
        }

        $since = isset($data['since']) ? (int) $data['since'] : 0;
        if ($since < 0) {
            $this->failFetch(
                $connection,
                'session',
                $session->id,
                ['request_id' => $requestId],
                'validation_failed',
                'since must be a non-negative integer (unix ms).',
            );

            return;
        }

        try {
            $result = $this->edits->fetchEditedSince($user, $session, $since);
        } catch (BusinessRuleException $e) {
            $this->failFetch($connection, 'session', $session->id, ['request_id' => $requestId], 'forbidden', $e->getMessage());

            return;
        }

        $this->replyFetch($connection, 'private-'.RealtimeChannel::session($session->id), 'ChatMessagesEditedFetched', [
            'request_id' => $requestId,
            'since' => $result['since'],
            'edits' => $result['edits'],
            'next_since' => $result['next_since'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function failFetchOnUser(Connection $connection, User $user, array $data, string $errorCode, string $message): void
    {
        $this->failFetch($connection, 'user', $user->id, $data, $errorCode, $message);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function failFetch(
        Connection $connection,
        string $channelKind,
        int $channelId,
        array $data,
        string $errorCode,
        string $message,
    ): void {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            return;
        }

        $channel = $channelKind === 'session'
            ? 'private-'.RealtimeChannel::session($channelId)
            : 'private-'.RealtimeChannel::user($channelId);

        $this->replyFetch($connection, $channel, 'ChatFetchFailed', [
            'request_id' => $requestId,
            'error_code' => $errorCode,
            'message' => $message,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function replyFetch(Connection $connection, string $channel, string $event, array $payload): void
    {
        if (! $this->socketResponder->send($connection, $channel, $event, $payload)) {
            return;
        }

        $this->realtime->recordFetchEventPublished($event);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requireRequestId(array $data): ?string
    {
        $requestId = $data['request_id'] ?? null;
        if (! is_string($requestId) || $requestId === '') {
            return null;
        }

        if (strlen($requestId) > self::FETCH_REQUEST_ID_MAX_LENGTH) {
            return null;
        }

        return $requestId;
    }

    /**
     * @param  AnonymousResourceCollection|Collection<int, ChatMessageListResource>|array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function resourcePayloadToArray(AnonymousResourceCollection|Collection|array $result): array
    {
        if (is_array($result)) {
            return $result;
        }

        if ($result instanceof AnonymousResourceCollection) {
            /** @var array<string, mixed> $payload */
            $payload = $result->response()->getData(true);

            return $payload;
        }

        return [
            'data' => $result
                ->map(fn (ChatMessageListResource $resource): array => $resource->resolve())
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleTyping(User $user, ChatSession $session, array $data): void
    {
        $isTyping = (bool) ($data['is_typing'] ?? false);
        $cacheKey = 'typing:session:'.$session->id.':user:'.$user->id;

        if ($isTyping) {
            Cache::put($cacheKey, true, self::TYPING_DEBOUNCE_SECONDS);
            $this->realtime->typingUpdated($session->id, $user->id, true);

            return;
        }

        Cache::forget($cacheKey);
        $this->realtime->typingUpdated($session->id, $user->id, false);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleSendMessage(User $user, ChatSession $session, array $data): void
    {
        $clientMessageId = $data['client_message_id'] ?? null;
        if (! is_string($clientMessageId) || $clientMessageId === '') {
            return;
        }

        $contentTypeRaw = $data['content_type'] ?? null;
        if (! is_string($contentTypeRaw)) {
            return;
        }

        $contentType = MessageContentType::tryFrom($contentTypeRaw);
        if ($contentType === null) {
            return;
        }

        $mediaKindRaw = $data['media_kind'] ?? null;
        $mediaViewModeRaw = $data['media_view_mode'] ?? null;

        $payload = new MessagePayload(
            contentType: $contentType,
            body: isset($data['body']) ? (string) $data['body'] : null,
            mediaRef: isset($data['media_ref']) ? (string) $data['media_ref'] : null,
            mediaKind: is_string($mediaKindRaw) ? MediaKind::tryFrom($mediaKindRaw) : null,
            replyToMessageId: isset($data['reply_to_message_id']) ? (int) $data['reply_to_message_id'] : null,
            mediaViewMode: is_string($mediaViewModeRaw)
                ? (MediaViewMode::tryFrom($mediaViewModeRaw) ?? MediaViewMode::Normal)
                : MediaViewMode::Normal,
            mediaViewDurationSeconds: isset($data['media_view_duration_seconds'])
                ? (int) $data['media_view_duration_seconds']
                : null,
            clientMessageId: $clientMessageId,
            replyToClientMessageId: isset($data['reply_to_client_message_id'])
                ? (string) $data['reply_to_client_message_id']
                : null,
        );

        Cache::forget('typing:session:'.$session->id.':user:'.$user->id);
        $this->realtime->typingUpdated($session->id, $user->id, false);

        $this->outbound->tryAcceptOutboundMessage($user, $session, $payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleMarkRead(User $user, ChatSession $session, array $data): void
    {
        $lastReadMessageId = (int) ($data['last_read_message_id'] ?? 0);
        if ($lastReadMessageId <= 0) {
            return;
        }

        try {
            $this->reads->acceptMarkRead($user, $session, $lastReadMessageId);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.mark_read_failed', [
                'user_id' => $user->id,
                'session_id' => $session->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleSetReaction(User $user, ChatSession $session, array $data): void
    {
        $messageId = (int) ($data['message_id'] ?? 0);
        $emojiRaw = $data['emoji'] ?? null;

        if ($messageId <= 0 || ! is_string($emojiRaw)) {
            return;
        }

        $message = ChatMessage::query()->find($messageId);
        if (! $message || $message->session_id !== $session->id) {
            return;
        }

        $emoji = ChatReactionEmoji::tryFrom($emojiRaw);
        if ($emoji === null) {
            return;
        }

        try {
            $this->reactions->acceptSetReaction($user, $session, $message, $emoji);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.set_reaction_failed', [
                'user_id' => $user->id,
                'message_id' => $messageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleRemoveReaction(User $user, ChatSession $session, array $data): void
    {
        $messageId = (int) ($data['message_id'] ?? 0);
        if ($messageId <= 0) {
            return;
        }

        $message = ChatMessage::query()->find($messageId);
        if (! $message || $message->session_id !== $session->id) {
            return;
        }

        try {
            $this->reactions->acceptRemoveReaction($user, $session, $message);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.remove_reaction_failed', [
                'user_id' => $user->id,
                'message_id' => $messageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleDeleteMessage(User $user, ChatSession $session, array $data): void
    {
        $messageId = isset($data['message_id']) ? (int) $data['message_id'] : 0;
        $clientMessageId = $data['client_message_id'] ?? null;
        $clientMessageId = is_string($clientMessageId) && $clientMessageId !== '' ? $clientMessageId : null;

        if ($messageId <= 0 && $clientMessageId === null) {
            return;
        }

        try {
            if ($messageId > 0) {
                $message = ChatMessage::query()->find($messageId);
                if (! $message || $message->session_id !== $session->id) {
                    return;
                }

                $this->deletes->deleteByMessageId($user, $message, $clientMessageId);
            } else {
                $this->deletes->deleteByClientMessageId($user, $session, (string) $clientMessageId);
            }
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.delete_message_failed', [
                'user_id' => $user->id,
                'session_id' => $session->id,
                'message_id' => $messageId > 0 ? $messageId : null,
                'client_message_id' => $clientMessageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleEditMessage(User $user, ChatSession $session, array $data): void
    {
        $messageId = isset($data['message_id']) ? (int) $data['message_id'] : 0;
        $clientMessageId = $data['client_message_id'] ?? null;
        $clientMessageId = is_string($clientMessageId) && $clientMessageId !== '' ? $clientMessageId : null;
        $body = isset($data['body']) ? (string) $data['body'] : '';

        if ($messageId <= 0 && $clientMessageId === null) {
            return;
        }

        try {
            if ($messageId > 0) {
                $message = ChatMessage::query()->find($messageId);
                if (! $message || $message->session_id !== $session->id) {
                    return;
                }

                $this->edits->editByMessageId($user, $message, $body, $clientMessageId);
            } else {
                $this->edits->editByClientMessageId($user, $session, (string) $clientMessageId, $body);
            }
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.edit_message_failed', [
                'user_id' => $user->id,
                'session_id' => $session->id,
                'message_id' => $messageId > 0 ? $messageId : null,
                'client_message_id' => $clientMessageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleOpenMediaView(User $user, ChatSession $session, array $data): void
    {
        $messageId = (int) ($data['message_id'] ?? 0);
        if ($messageId <= 0) {
            return;
        }

        $message = ChatMessage::query()->find($messageId);
        if (! $message || $message->content_type !== MessageContentType::Media) {
            return;
        }

        try {
            $this->mediaViews->acceptOpenView($user, $session, $message);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.open_media_view_failed', [
                'user_id' => $user->id,
                'message_id' => $messageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleCloseMediaView(User $user, ChatSession $session, array $data): void
    {
        $messageId = (int) ($data['message_id'] ?? 0);
        if ($messageId <= 0) {
            return;
        }

        $message = ChatMessage::query()->find($messageId);
        if (! $message) {
            return;
        }

        $elapsedMs = isset($data['elapsed_ms']) ? (int) $data['elapsed_ms'] : null;

        try {
            $this->mediaViews->acceptCloseView($user, $session, $message, $elapsedMs);
        } catch (BusinessRuleException $e) {
            Log::debug('realtime.client_event.close_media_view_failed', [
                'user_id' => $user->id,
                'message_id' => $messageId,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function parseSessionId(string $channel): ?int
    {
        if (! preg_match('/^private-session\.(\d+)$/', $channel, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    private function parseUserId(string $channel): ?int
    {
        if (! preg_match('/^private-user\.(\d+)$/', $channel, $matches)) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeData(mixed $data): array
    {
        if (is_array($data)) {
            return $data;
        }

        if (is_string($data) && Str::isJson($data)) {
            $decoded = json_decode($data, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
