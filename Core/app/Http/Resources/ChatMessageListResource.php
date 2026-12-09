<?php

namespace App\Http\Resources;

use App\Enums\MediaState;
use App\Models\ChatMessage;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Support\SupportMessageSenderMask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChatMessage */
class ChatMessageListResource extends JsonResource
{
    /**
     * @param  array<int, list<array{emoji: string, count: int, reacted: bool}>>  $reactionsByMessageId
     * @param  array<int, MediaState|null>  $mediaStatesByMessageId
     */
    public function __construct(
        $resource,
        private readonly ?MemberChatInbox $inbox = null,
        private readonly ?User $viewer = null,
        private readonly array $reactionsByMessageId = [],
        private readonly array $mediaStatesByMessageId = [],
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $viewer = $this->viewer ?? $request->user();
        $inbox = $this->inbox;
        $isOwn = $viewer && $this->sender_id === $viewer->id;

        $mediaState = $this->mediaStatesByMessageId[$this->id] ?? null;

        $displaySenderId = $this->maskedSenderId($viewer);

        $data = [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'sender_id' => $displaySenderId,
            // Lets either side bind a pending row to the stored id instead of guessing from
            // body + timestamp. Mirrors ChatMessageRealtimeResource, which already sends
            // this key to the recipient too; listing it only for the sender would strand
            // the recipient's ephemeral row.
            'client_message_id' => $this->when(
                $this->client_message_id !== null,
                fn (): ?string => $this->client_message_id,
            ),
            'content_type' => $this->content_type->value,
            'body' => $this->body,
            'media_ref' => $this->media_ref,
            'media_kind' => $this->media_kind?->value,
            'media_view_mode' => $this->media_view_mode?->value ?? 'Normal',
            'media_view_duration_seconds' => $this->media_view_duration_seconds,
            'media_state' => $mediaState?->value,
            'system_event' => $this->system_event,
            'metadata' => $this->metadata,
            'reply_to_message_id' => $this->relationLoaded('replyTo') && ! $this->replyTo
                ? null
                : $this->reply_to_message_id,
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
            'reactions' => $this->reactionsByMessageId[$this->id] ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'is_edited' => $this->edited_at !== null,
        ];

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
