<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Enums\ChatProductLine;
use App\Models\ChatMessage;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatInboxListCache;
use App\Services\Chat\ChatInboxListCachePatcher;
use App\Services\Chat\ChatMessageListCache;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Support\SupportAgentRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishChatMessageRealtimeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $messageId,
        public readonly int $sessionId,
        public readonly int $senderId,
        public readonly ?string $clientMessageId = null,
    ) {
        $this->onQueue(ActionQueue::RealtimeBroadcast->value);
    }

    public function handle(
        MemberRealtimeBroadcaster $realtime,
        NahsenasMetrics $metrics,
        ChatMessageListCache $messageListCache,
        ChatInboxListCache $inboxListCache,
        ChatInboxListCachePatcher $inboxListCachePatcher,
    ): void {
        $started = microtime(true);

        $message = ChatMessage::query()
            ->with(['replyTo', 'session.memberOne', 'session.memberTwo'])
            ->find($this->messageId);

        $session = $message?->session;

        if (! $message || ! $session || $session->id !== $this->sessionId) {
            return;
        }

        if ($session->product_line === ChatProductLine::Support) {
            $this->publishSupportMessage(
                $realtime,
                $messageListCache,
                $inboxListCache,
                app(SupportAgentRegistry::class),
                $message,
                $session,
            );

            if ($metrics->enabled()) {
                $metrics->recordChatRealtimePublishDuration(microtime(true) - $started);
            }

            return;
        }

        $sender = $session->member_one_id === $this->senderId
            ? $session->memberOne
            : $session->memberTwo;

        $recipient = $session->member_one_id === $this->senderId
            ? $session->memberTwo
            : $session->memberOne;

        if (! $sender || ! $recipient) {
            return;
        }

        $inboxes = MemberChatInbox::query()
            ->where('session_id', $session->id)
            ->whereIn('user_id', [$sender->id, $recipient->id])
            ->get()
            ->keyBy('user_id');

        $messageListCache->invalidateForSessionParticipants(
            $session->id,
            $sender->id,
            $recipient->id,
        );
        $inboxListCachePatcher->patchForInboxRows(...$inboxes->values()->all());

        $realtime->chatMessage(
            $session,
            $message,
            $recipient,
            $inboxes->get($recipient->id),
        );
        $realtime->chatMessageSent(
            $session,
            $message,
            $sender,
            $inboxes->get($sender->id),
            $this->clientMessageId,
        );

        if ($metrics->enabled()) {
            $metrics->recordChatRealtimePublishDuration(microtime(true) - $started);
        }
    }

    private function publishSupportMessage(
        MemberRealtimeBroadcaster $realtime,
        ChatMessageListCache $messageListCache,
        ChatInboxListCache $inboxListCache,
        SupportAgentRegistry $supportAgents,
        ChatMessage $message,
        $session,
    ): void {
        $sender = User::query()->find($this->senderId);
        if (! $sender) {
            return;
        }

        $participantIds = array_values(array_unique(array_filter(array_merge(
            [$session->member_one_id],
            $supportAgents->allSupportAgentIds(),
        ))));

        $messageListCache->invalidateForSessionParticipants(
            $session->id,
            ...$participantIds,
        );
        $inboxListCache->invalidateForUsers(...$participantIds);

        $inboxes = MemberChatInbox::query()
            ->where('session_id', $session->id)
            ->whereIn('user_id', $participantIds)
            ->get()
            ->keyBy('user_id');

        $isMemberSender = $session->member_one_id === $sender->id;

        if ($isMemberSender) {
            $realtime->chatMessageSent(
                $session,
                $message,
                $sender,
                $inboxes->get($sender->id),
                $this->clientMessageId,
            );

            foreach ($supportAgents->allSupportAgentIds() as $agentId) {
                $agent = User::query()->find($agentId);
                if (! $agent) {
                    continue;
                }

                $realtime->chatMessage(
                    $session,
                    $message,
                    $agent,
                    $inboxes->get($agent->id),
                );
            }

            return;
        }

        $member = $session->memberOne;
        if ($member) {
            $realtime->chatMessage(
                $session,
                $message,
                $member,
                $inboxes->get($member->id),
            );
        }

        $realtime->chatMessageSent(
            $session,
            $message,
            $sender,
            $inboxes->get($sender->id),
            $this->clientMessageId,
        );

        foreach ($supportAgents->allSupportAgentIds() as $agentId) {
            if ($agentId === $sender->id) {
                continue;
            }

            $agent = User::query()->find($agentId);
            if (! $agent) {
                continue;
            }

            $realtime->chatMessage(
                $session,
                $message,
                $agent,
                $inboxes->get($agent->id),
            );
        }
    }
}
