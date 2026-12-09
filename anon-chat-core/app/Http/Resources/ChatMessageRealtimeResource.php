<?php

namespace App\Http\Resources;

use App\Models\ChatMessage;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use App\Services\Chat\ChatMediaViewService;
use App\Services\Support\SupportMessageSenderMask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChatMessage */
class ChatMessageRealtimeResource extends JsonResource
{
    public function __construct(
        $resource,
        private readonly ?MemberChatInbox $inbox = null,
        private readonly ?User $viewer = null,
        private readonly ?string $clientMessageId = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $viewer = $this->viewer ?? $request->user();
        $inbox = $this->inbox;
        $isOwn = $viewer && $this->sender_id === $viewer->id;

        $mediaViewService = app(ChatMediaViewService::class);
        $mediaState = $viewer
            ? $mediaViewService->resolveMediaState($viewer, $this->resource)
            : null;

        $displaySenderId = $this->maskedSenderId($viewer);

        $data = [
            'realtime_payload_version' => (int) config('nahsenas.integration_contract.realtime_payload_version', 2),
            'id' => $this->id,
            'session_id' => $this->session_id,
            'sender_id' => $displaySenderId,
            'content_type' => $this->content_type->value,
            'body' => $this->body,
            'media_ref' => $this->media_ref,
            'media_kind' => $this->media_kind?->value,
            'media_view_mode' => $this->media_view_mode?->value ?? 'Normal',
            'media_view_duration_seconds' => $this->media_view_duration_seconds,
            'media_state' => $mediaState?->value,
            'media_url' => $this->media_ref && $viewer && $mediaState
                ? $mediaViewService->resolveMediaUrl($viewer, $this->resource, $mediaState)
                : ($this->media_ref ? app(ChatMediaService::class)->signedUrl($this->media_ref) : null),
            'thumbnail_url' => $this->media_ref && $viewer && $mediaState
                ? $mediaViewService->resolveThumbnailUrl($viewer, $this->resource, $mediaState)
                : null,
            'system_event' => $this->system_event,
            'metadata' => $this->metadata,
            'reply_to_message_id' => $this->reply_to_message_id,
            'reply_to' => $this->when(
                $this->relationLoaded('replyTo') && $this->replyTo,
                fn () => [
                    'id' => $this->replyTo->id,
                    'sender_id' => $this->maskedSenderId($viewer, $this->replyTo->sender_id),
                    'content_type' => $this->replyTo->content_type->value,
                    'body' => $this->replyTo->body,
                    'media_ref' => $this->replyTo->media_ref,
                    'media_kind' => $this->replyTo->media_kind?->value,
                ],
            ),
            'reactions' => [],
            'created_at' => $this->created_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'is_edited' => $this->edited_at !== null,
        ];

        if ($this->clientMessageId !== null) {
            $data['client_message_id'] = $this->clientMessageId;
        }

        if ($inbox && $viewer) {
            if ($isOwn) {
                $partnerReadThrough = $inbox->partner_last_read_message_id ?? 0;
                $data['read_state'] = $this->id <= $partnerReadThrough ? 'read' : 'sent';
            } else {
                $readThrough = $inbox->last_read_message_id ?? 0;
                $data['is_read'] = $this->id <= $readThrough;
            }
        }

        return $data;
    }

    private function maskedSenderId(?User $viewer, ?int $senderId = null): ?int
    {
        $senderId ??= $this->sender_id;
        $session = $this->relationLoaded('session')
            ? $this->session
            : \App\Models\ChatSession::query()->find($this->session_id);

        if (! $session) {
            return $senderId;
        }

        return app(SupportMessageSenderMask::class)->maskSenderIdForViewer($viewer, $session, $senderId);
    }
}
