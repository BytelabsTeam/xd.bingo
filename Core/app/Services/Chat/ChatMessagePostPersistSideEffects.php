<?php

namespace App\Services\Chat;

use App\Enums\ChatProductLine;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Support\SupportMessageNotificationDispatcher;

class ChatMessagePostPersistSideEffects
{
    public function __construct(
        private readonly ChatInboxService $inbox,
        private readonly ChatInboxListCachePatcher $inboxListCachePatcher,
        private readonly IntegrationEventDispatcher $events,
        private readonly SupportMessageNotificationDispatcher $supportNotifications,
    ) {}

    public function run(ChatSession $session, ChatMessage $message, User $sender): void
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        $this->inbox->syncInboxForNewMessage($session, $message, $sender->id);

        $participantIds = array_values(array_filter([
            $session->member_one_id,
            $session->member_two_id,
        ]));

        $inboxRows = collect();

        if ($participantIds !== []) {
            $inboxRows = MemberChatInbox::query()
                ->where('session_id', $session->id)
                ->whereIn('user_id', $participantIds)
                ->get();

            $this->inboxListCachePatcher->patchForInboxRows(...$inboxRows->all());
        }

        $recipientId = $session->member_one_id === $sender->id
            ? $session->member_two_id
            : $session->member_one_id;

        // Support sessions have no member_two; agents are fan-out recipients.
        // Handle before the null-partner early return so member → agent notifications still fire.
        if ($session->product_line === ChatProductLine::Support) {
            $recipientMuted = $recipientId !== null && $inboxRows->first(
                fn (MemberChatInbox $row): bool => $row->user_id === $recipientId && $row->muted_at !== null,
            ) !== null;

            if (! $recipientMuted) {
                $this->supportNotifications->dispatch($session, $message, $sender);
            }

            return;
        }

        if ($recipientId === null) {
            return;
        }

        $recipientMuted = $inboxRows->first(
            fn (MemberChatInbox $row): bool => $row->user_id === $recipientId && $row->muted_at !== null,
        ) !== null;

        $recipient = User::query()->find($recipientId);

        if (! $recipient) {
            return;
        }

        $this->inbox->broadcastInboxesForSession($session);

        if ($recipientMuted) {
            return;
        }

        $this->events->dispatchChatMessageNotificationAndWebhook($recipient, $message, [
            'product_line' => $session->product_line->value,
        ], queueWebhookOnly: true);
    }
}
