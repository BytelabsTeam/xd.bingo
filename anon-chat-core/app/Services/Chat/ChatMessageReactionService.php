<?php

namespace App\Services\Chat;

use App\Enums\ChatReactionEmoji;
use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatMessageResource;
use App\Jobs\PersistChatReactionJob;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class ChatMessageReactionService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatInboxService $inbox,
        private readonly ChatReactionSummaryBuilder $summary,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    public function acceptSetReaction(
        User $user,
        ChatSession $session,
        ChatMessage $message,
        ChatReactionEmoji $emoji,
    ): void {
        $this->access->assertCanAccessSession($user, $session);

        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot react to system messages.',
                ApiErrorCode::ChatCannotReactSystem,
            );
        }

        $reactions = $this->summary->buildForMessageDetailAfterPendingAction(
            $message->id,
            $user->id,
            'set',
            $emoji,
        );

        $lastMessageReactionsSummary = $this->inboxLastMessageReactionsSummaryAfterPendingAction(
            $session,
            $message,
            $user->id,
            'set',
            $emoji,
        );

        $this->realtime->reactionUpdated(
            $session,
            $message,
            $user,
            'set',
            $emoji,
            $reactions,
            $lastMessageReactionsSummary,
        );

        PersistChatReactionJob::dispatch($user->id, $message->id, 'set', $emoji->value);
    }

    public function acceptRemoveReaction(User $user, ChatSession $session, ChatMessage $message): void
    {
        $this->access->assertCanAccessSession($user, $session);

        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot react to system messages.',
                ApiErrorCode::ChatCannotReactSystem,
            );
        }

        $reactions = $this->summary->buildForMessageDetailAfterPendingAction(
            $message->id,
            $user->id,
            'remove',
        );

        $lastMessageReactionsSummary = $this->inboxLastMessageReactionsSummaryAfterPendingAction(
            $session,
            $message,
            $user->id,
            'remove',
        );

        $this->realtime->reactionUpdated(
            $session,
            $message,
            $user,
            'remove',
            null,
            $reactions,
            $lastMessageReactionsSummary,
        );

        PersistChatReactionJob::dispatch($user->id, $message->id, 'remove');
    }

    public function setReaction(
        User $user,
        ChatMessage $message,
        ChatReactionEmoji $emoji,
        bool $broadcast = true,
    ): ChatMessageResource {
        $session = $message->session()->firstOrFail();
        $this->access->assertCanAccessSession($user, $session);

        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot react to system messages.',
                ApiErrorCode::ChatCannotReactSystem,
            );
        }

        DB::transaction(function () use ($user, $message, $emoji): void {
            ChatMessageReaction::query()->updateOrCreate(
                [
                    'message_id' => $message->id,
                    'user_id' => $user->id,
                ],
                [
                    'emoji' => $emoji,
                    'created_at' => now(),
                ],
            );
        });

        $this->inbox->refreshReactionsSummaryForMessage($message->fresh());

        $session = $message->session()->firstOrFail();
        if ($broadcast) {
            $this->realtime->reactionUpdated($session, $message->fresh(['reactions']), $user, 'set', $emoji);
        }
        $this->inbox->broadcastInboxesForMessage($message->fresh());

        return $this->messageResource($user, $message->fresh(['replyTo', 'reactions']));
    }

    public function removeReaction(
        User $user,
        ChatMessage $message,
        bool $broadcast = true,
    ): ChatMessageResource {
        $session = $message->session()->firstOrFail();
        $this->access->assertCanAccessSession($user, $session);

        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot react to system messages.',
                ApiErrorCode::ChatCannotReactSystem,
            );
        }

        ChatMessageReaction::query()
            ->where('message_id', $message->id)
            ->where('user_id', $user->id)
            ->delete();

        $this->inbox->refreshReactionsSummaryForMessage($message->fresh());

        $session = $message->session()->firstOrFail();
        if ($broadcast) {
            $this->realtime->reactionUpdated($session, $message->fresh(['reactions']), $user, 'remove');
        }
        $this->inbox->broadcastInboxesForMessage($message->fresh());

        return $this->messageResource($user, $message->fresh(['replyTo', 'reactions']));
    }

    /**
     * @return list<array{emoji: string, count: int, includes_me: bool}>|null
     */
    private function inboxLastMessageReactionsSummaryAfterPendingAction(
        ChatSession $session,
        ChatMessage $message,
        int $actorUserId,
        string $action,
        ?ChatReactionEmoji $emoji = null,
    ): ?array {
        $isLastMessage = MemberChatInbox::query()
            ->where('session_id', $session->id)
            ->where('last_message_id', $message->id)
            ->exists();

        if (! $isLastMessage) {
            return null;
        }

        return $this->summary->buildForMessageAfterPendingAction(
            $message->id,
            $actorUserId,
            $action,
            $emoji,
        );
    }

    private function messageResource(User $user, ChatMessage $message): ChatMessageResource
    {
        $inbox = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $message->session_id)
            ->first();

        return new ChatMessageResource($message, $inbox, $user);
    }
}
