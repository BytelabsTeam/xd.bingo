<?php

namespace App\Services\Support;

use App\Enums\MemberEventType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Notification\MemberNotificationService;
use App\Services\Realtime\MemberRealtimeBroadcaster;

class SupportMessageNotificationDispatcher
{
    public function __construct(
        private readonly SupportAgentRegistry $agents,
        private readonly SupportMessageSenderMask $senderMask,
        private readonly MemberNotificationService $notifications,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly IntegrationEventDispatcher $integrationEvents,
        private readonly ChatInboxService $inbox,
    ) {}

    public function dispatch(ChatSession $session, ChatMessage $message, User $sender): void
    {
        $this->inbox->broadcastInboxesForSession($session);

        if ($session->member_one_id === $sender->id) {
            $this->dispatchMemberMessage($session, $message, $sender);

            return;
        }

        if ($this->agents->isSupportAgent($sender)) {
            $this->dispatchAgentMessage($session, $message, $sender);
        }
    }

    private function dispatchMemberMessage(ChatSession $session, ChatMessage $message, User $member): void
    {
        $basePayload = $this->buildMessagePayload($session, $message, $member);

        foreach ($this->agents->allSupportAgentIds() as $agentId) {
            $agent = User::query()->find($agentId);
            if (! $agent) {
                continue;
            }

            $payload = array_merge($basePayload, [
                'member_user_id' => $member->id,
                'member_display_name' => $member->display_name,
            ]);

            $notification = $this->notifications->emit(
                MemberEventType::SupportUserMessageReceived,
                $agent,
                $payload,
            );
            $this->realtime->notification($notification, $agent);
            $this->integrationEvents->dispatchWebhookToActivePlatform(
                $agent,
                MemberEventType::SupportUserMessageReceived,
                $payload,
                queueOnly: true,
            );
        }
    }

    private function dispatchAgentMessage(ChatSession $session, ChatMessage $message, User $agent): void
    {
        $member = User::query()->find($session->member_one_id);
        if (! $member) {
            return;
        }

        $memberPayload = $this->senderMask->maskPayloadForMemberRecipient(
            $this->buildMessagePayload($session, $message, $member),
            $session,
            $member,
        );

        $notification = $this->notifications->emit(
            MemberEventType::ChatMessageReceived,
            $member,
            $memberPayload,
        );
        $this->realtime->notification($notification, $member);
        $this->integrationEvents->dispatchWebhookToActivePlatform(
            $member,
            MemberEventType::ChatMessageReceived,
            $memberPayload,
            queueOnly: true,
        );

        $activityPayload = array_merge($this->buildMessagePayload($session, $message, $agent), [
            'session_id' => $session->id,
            'member_user_id' => $member->id,
            'member_display_name' => $member->display_name,
            'acting_agent_id' => $agent->id,
            'acting_agent_display_name' => $agent->display_name,
        ]);

        foreach ($this->agents->allSupportAgentIds() as $agentId) {
            if ($agentId === $agent->id) {
                continue;
            }

            $peer = User::query()->find($agentId);
            if (! $peer) {
                continue;
            }

            $peerNotification = $this->notifications->emit(
                MemberEventType::SupportAgentActivity,
                $peer,
                $activityPayload,
            );
            $this->realtime->notification($peerNotification, $peer);
            $this->integrationEvents->dispatchWebhookToActivePlatform(
                $peer,
                MemberEventType::SupportAgentActivity,
                $activityPayload,
                queueOnly: true,
            );
        }
    }

    /** @return array<string, mixed> */
    private function buildMessagePayload(ChatSession $session, ChatMessage $message, User $recipient): array
    {
        $mediaViewService = app(\App\Services\Chat\ChatMediaViewService::class);
        $mediaState = $mediaViewService->resolveMediaState($recipient, $message);
        $mediaUrl = $mediaViewService->resolveMediaUrl($recipient, $message, $mediaState);

        return [
            'message_id' => $message->id,
            'session_id' => $message->session_id,
            'content_type' => $message->content_type->value,
            'body' => $message->body,
            'media_ref' => $message->media_ref,
            'media_kind' => $message->media_kind?->value,
            'media_view_mode' => $message->media_view_mode?->value ?? 'Normal',
            'media_state' => $mediaState->value,
            'media_url' => $mediaUrl,
            'system_event' => $message->system_event,
            'sender_id' => $message->sender_id,
            'created_at' => $message->created_at?->toIso8601String(),
            'product_line' => $session->product_line->value,
        ];
    }
}
