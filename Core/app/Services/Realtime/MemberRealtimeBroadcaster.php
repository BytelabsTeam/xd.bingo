<?php

namespace App\Services\Realtime;

use App\Enums\ChatReactionEmoji;
use App\Enums\MemberEventType;
use App\Events\Realtime\ChatInboxBroadcast;
use App\Events\Realtime\ChatInboxFetchedBroadcast;
use App\Events\Realtime\ChatFetchFailedBroadcast;
use App\Events\Realtime\ChatMessageBroadcast;
use App\Events\Realtime\ChatMessageQueuedBroadcast;
use App\Events\Realtime\ChatMessageSentBroadcast;
use App\Events\Realtime\ChatMessageSentQueuedBroadcast;
use App\Events\Realtime\ChatMessageDeletedBroadcast;
use App\Events\Realtime\ChatSessionDeletedBroadcast;
use App\Events\Realtime\ChatMessageUpdatedBroadcast;
use App\Events\Realtime\ChatMessagesFetchedBroadcast;
use App\Events\Realtime\ChatReactionBroadcast;
use App\Events\Realtime\ChatReadReceiptBroadcast;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Events\Realtime\GameSessionUpdatedBroadcast;
use App\Events\Realtime\RandomMatchStatusBroadcast;
use App\Events\Realtime\TruthOrDareMatchStatusBroadcast;
use App\Events\Realtime\QuizBattleMatchStatusBroadcast;
use App\Events\Realtime\TypingUpdatedBroadcast;
use App\Events\Realtime\TypingUpdatedQueuedBroadcast;
use App\Http\Resources\ChatGameSessionResource;
use App\Http\Resources\RandomMatchStatusResource;
use App\Jobs\DispatchWebPushNotificationJob;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberNotification;
use App\Models\User;
use App\Services\Chat\ChatInboxListCachePatcher;
use App\Services\Chat\ChatReactionSummaryBuilder;
use App\Services\Notification\MemberNotificationService;
use App\Services\Observability\NahsenasMetrics;

class MemberRealtimeBroadcaster
{
    public function __construct(
        private readonly MemberNotificationService $notifications,
        private readonly NahsenasMetrics $metrics,
        private readonly ChatReactionSummaryBuilder $reactionSummary,
        private readonly ChatInboxListCachePatcher $inboxListCachePatcher,
    ) {}

    public function notification(MemberNotification $notification, User $user): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        if (! $this->shouldPushEvent($user, $notification->event_type)) {
            return;
        }

        MemberNotificationBroadcast::dispatch($notification, $user->id);
        $this->recordPublished('MemberNotificationReceived', $notification->event_type->value);

        DispatchWebPushNotificationJob::dispatch($notification->id, $user->id)->afterCommit();
    }

    public function chatMessage(
        ChatSession $session,
        ChatMessage $message,
        User $recipient,
        ?MemberChatInbox $recipientInbox = null,
        ?string $clientMessageId = null,
    ): void {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        if ($this->shouldPushEvent($recipient, MemberEventType::ChatMessageReceived)) {
            $this->publishChatMessageReceived($session, $message, $recipient, $recipientInbox, $clientMessageId);
            $this->recordPublished('ChatMessageReceived', MemberEventType::ChatMessageReceived->value);
        }
    }

    public function chatMessageSent(
        ChatSession $session,
        ChatMessage $message,
        User $sender,
        ?MemberChatInbox $senderInbox = null,
        ?string $clientMessageId = null,
    ): void {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        $this->publishChatMessageSent($session, $message, $sender, $senderInbox, $clientMessageId);
        $this->recordPublished('ChatMessageSent', 'sent');
    }

    public function typingUpdated(int $sessionId, int $userId, bool $isTyping): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        if ($this->shouldQueueChatBroadcast()) {
            TypingUpdatedQueuedBroadcast::dispatch($sessionId, $userId, $isTyping);

            return;
        }

        TypingUpdatedBroadcast::dispatch($sessionId, $userId, $isTyping);
        $this->recordPublished('TypingUpdated', $isTyping ? 'typing' : 'idle');
    }

    public function inboxUpdated(MemberChatInbox $row, User $viewer): void
    {
        $this->inboxListCachePatcher->patchForInboxRows($row);

        if (! $this->broadcastingEnabled()) {
            return;
        }

        $row->loadMissing('lastMessage');

        ChatInboxBroadcast::dispatch($row, $viewer);
        $this->recordPublished('ChatInboxUpdated', 'inbox');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function inboxFetched(User $viewer, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatInboxFetchedBroadcast::dispatch($viewer->id, $payload);
        $this->recordPublished('ChatInboxFetched', 'fetch');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function messagesFetched(int $sessionId, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatMessagesFetchedBroadcast::dispatch($sessionId, $payload);
        $this->recordPublished('ChatMessagesFetched', 'fetch');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function fetchFailed(string $channelKind, int $channelId, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatFetchFailedBroadcast::dispatch($channelKind, $channelId, $payload);
        $this->recordPublished('ChatFetchFailed', 'fetch');
    }

    public function recordFetchEventPublished(string $eventName): void
    {
        $this->recordPublished($eventName, 'fetch');
    }

    public function readReceipt(
        ChatSession $session,
        User $reader,
        int $lastReadMessageId,
        int $partnerLastReadMessageId,
    ): void {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatReadReceiptBroadcast::dispatch($session->id, [
            'session_id' => $session->id,
            'reader_user_id' => $reader->id,
            'last_read_message_id' => $lastReadMessageId,
            'partner_last_read_message_id' => $partnerLastReadMessageId,
        ]);
        $this->recordPublished('ChatReadReceiptUpdated', 'read');
    }

    public function reactionUpdated(
        ChatSession $session,
        ChatMessage $message,
        User $actor,
        string $action,
        ?ChatReactionEmoji $emoji = null,
        ?array $reactions = null,
        ?array $lastMessageReactionsSummary = null,
    ): void {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        if ($reactions === null) {
            $reactions = $this->reactionSummary->buildForMessageDetail($message->id, null);
        }

        if ($lastMessageReactionsSummary === null) {
            $lastMessageReactionsSummary = MemberChatInbox::query()
                ->where('session_id', $session->id)
                ->where('last_message_id', $message->id)
                ->value('last_message_reactions_summary');
        }

        ChatReactionBroadcast::dispatch($session->id, [
            'session_id' => $session->id,
            'message_id' => $message->id,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'emoji' => $emoji?->value,
            'reactions' => $reactions,
            'last_message_reactions_summary' => $lastMessageReactionsSummary,
        ]);
        $this->recordPublished('ChatReactionUpdated', 'reaction');
    }

    public function messageUpdated(
        ChatMessage $message,
        User $viewer,
        ?MemberChatInbox $inbox = null,
    ): void {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatMessageUpdatedBroadcast::dispatch($message, $viewer, $inbox);
        $this->recordPublished('ChatMessageUpdated', 'message');
    }

    /**
     * @param  array{
     *     session_id: int,
     *     message_id: int|null,
     *     client_message_id: string|null,
     *     deleted_by_user_id: int,
     *     deleted_at: string
     * }  $payload
     */
    public function messageDeleted(int $sessionId, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatMessageDeletedBroadcast::dispatch($sessionId, $payload);
        $this->recordPublished('ChatMessageDeleted', 'message');
    }

    /**
     * @param  array{
     *     session_id: int,
     *     for_both: bool,
     *     deleted_by_user_id: int,
     *     deleted_at: string,
     *     history_cleared_before_message_id: int|null
     * }  $payload
     */
    public function sessionDeleted(int $userId, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        ChatSessionDeletedBroadcast::dispatch($userId, $payload);
        $this->recordPublished('ChatSessionDeleted', 'session');
    }

    public function randomMatchStatus(User $user, RandomMatchStatusResource $status): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        RandomMatchStatusBroadcast::dispatch($user->id, $status->resolve());
        $this->recordPublished('RandomMatchStatusUpdated', 'match');
    }

    public function gameSessionUpdated(ChatSession $session, ChatGameSession $game, User $viewer): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        $resource = new ChatGameSessionResource($game, $viewer, $session);
        GameSessionUpdatedBroadcast::dispatch($session->id, $viewer->id, $resource->resolve());
        $this->recordPublished('GameSessionUpdated', 'game');
    }

    public function truthOrDareMatchStatus(User $user, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        TruthOrDareMatchStatusBroadcast::dispatch($user->id, $payload);
        $this->recordPublished('TruthOrDareMatchStatusUpdated', 'game_match');
    }

    public function quizBattleMatchStatus(User $user, array $payload): void
    {
        if (! $this->broadcastingEnabled()) {
            return;
        }

        QuizBattleMatchStatusBroadcast::dispatch($user->id, $payload);
        $this->recordPublished('QuizBattleMatchStatusUpdated', 'game_match');
    }

    private function shouldPushEvent(User $user, MemberEventType $eventType): bool
    {
        $preferences = $this->notifications->getPreferences($user);
        $events = $preferences['events'] ?? [];

        return (bool) ($events[$eventType->value] ?? true);
    }

    private function broadcastingEnabled(): bool
    {
        $connection = config('broadcasting.default', 'null');

        return is_string($connection) && $connection !== 'null';
    }

    private function recordPublished(string $eventName, string $category): void
    {
        if (! $this->metrics->enabled()) {
            return;
        }

        $this->metrics->incrementRealtimeEventPublished($eventName, $category);
    }

    private function publishChatMessageReceived(
        ChatSession $session,
        ChatMessage $message,
        User $recipient,
        ?MemberChatInbox $recipientInbox,
        ?string $clientMessageId = null,
    ): void {
        if ($this->shouldQueueChatBroadcast()) {
            ChatMessageQueuedBroadcast::dispatch($message, $session, $recipient, $recipientInbox, $clientMessageId);

            return;
        }

        if ($this->immediateChatBroadcastEnabled()) {
            broadcast(new ChatMessageBroadcast($message, $session, $recipient, $recipientInbox, $clientMessageId));

            return;
        }

        ChatMessageQueuedBroadcast::dispatch($message, $session, $recipient, $recipientInbox, $clientMessageId);
    }

    private function publishChatMessageSent(
        ChatSession $session,
        ChatMessage $message,
        User $sender,
        ?MemberChatInbox $senderInbox,
        ?string $clientMessageId,
    ): void {
        if ($this->shouldQueueChatBroadcast()) {
            ChatMessageSentQueuedBroadcast::dispatch($message, $session, $sender, $senderInbox, $clientMessageId);

            return;
        }

        if ($this->immediateChatBroadcastEnabled()) {
            broadcast(new ChatMessageSentBroadcast($message, $session, $sender, $senderInbox, $clientMessageId));

            return;
        }

        ChatMessageSentQueuedBroadcast::dispatch($message, $session, $sender, $senderInbox, $clientMessageId);
    }

    private function shouldQueueChatBroadcast(): bool
    {
        return ReverbClientEventScope::active();
    }

    private function immediateChatBroadcastEnabled(): bool
    {
        return (bool) config('nahsenas.chat_realtime.immediate_broadcast', true);
    }
}
