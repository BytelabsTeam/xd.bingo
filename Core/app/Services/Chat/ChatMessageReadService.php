<?php

namespace App\Services\Chat;

use App\Exceptions\BusinessRuleException;
use App\Jobs\PersistChatReadJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class ChatMessageReadService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatInboxService $inbox,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    public function acceptMarkRead(User $user, ChatSession $session, int $lastReadMessageId): void
    {
        $this->access->assertCanAccessSession($user, $session);

        $viewerRow = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $session->id)
            ->first();

        $partnerLastRead = (int) ($viewerRow?->partner_last_read_message_id ?? 0);

        $this->realtime->readReceipt(
            $session,
            $user,
            max((int) ($viewerRow?->last_read_message_id ?? 0), $lastReadMessageId),
            $partnerLastRead,
        );

        PersistChatReadJob::dispatch($user->id, $session->id, $lastReadMessageId);
    }

    public function markRead(
        User $user,
        ChatSession $session,
        int $lastReadMessageId,
        bool $broadcast = true,
    ): MemberChatInbox {
        $this->access->assertCanAccessSession($user, $session);

        $message = ChatMessage::query()->find($lastReadMessageId);

        if (! $message || $message->session_id !== $session->id) {
            throw new BusinessRuleException(
                'Could not update read status for this conversation.',
                ApiErrorCode::ChatInvalidReadCursor,
            );
        }

        $latestId = (int) ChatMessage::query()
            ->where('session_id', $session->id)
            ->max('id');

        if ($lastReadMessageId > $latestId) {
            throw new BusinessRuleException(
                'Could not update read status for this conversation.',
                ApiErrorCode::ChatInvalidReadCursor,
            );
        }

        $viewerRow = $this->findInboxRow($user, $session);
        $partnerLastRead = 0;

        DB::transaction(function () use ($user, $session, $lastReadMessageId, $viewerRow, &$partnerLastRead): void {
            $newCursor = max($viewerRow->last_read_message_id ?? 0, $lastReadMessageId);

            $viewerRow->update([
                'last_read_message_id' => $newCursor,
                'unread_count' => 0,
            ]);

            foreach ($this->access->participantUserIds($session) as $participantId) {
                if ($participantId === $user->id) {
                    continue;
                }

                $partnerRow = MemberChatInbox::query()
                    ->where('user_id', $participantId)
                    ->where('session_id', $session->id)
                    ->first();

                if (! $partnerRow) {
                    continue;
                }

                $previous = $partnerRow->partner_last_read_message_id ?? 0;
                if ($newCursor > $previous) {
                    $partnerRow->update(['partner_last_read_message_id' => $newCursor]);
                    $partnerLastRead = $newCursor;
                } else {
                    $partnerLastRead = $previous;
                }
            }
        });

        if ($broadcast) {
            $this->realtime->readReceipt($session, $user, (int) $viewerRow->fresh()->last_read_message_id, $partnerLastRead);
        }

        $this->inbox->broadcastInboxesForSession($session);

        return $viewerRow->fresh(['lastMessage']);
    }

    private function findInboxRow(User $user, ChatSession $session): MemberChatInbox
    {
        $row = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $session->id)
            ->first();

        if (! $row) {
            throw new BusinessRuleException(
                'This conversation is not in your inbox.',
                ApiErrorCode::ChatNoInboxEntry,
            );
        }

        return $row;
    }
}
