<?php

namespace App\Http\Resources;

use App\Models\MemberChatInbox;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MemberChatInbox */
class SupportInboxItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $session = $this->whenLoaded('session', fn () => $this->session);
        $member = $session?->memberOne;

        return [
            'session_id' => $this->session_id,
            'member' => $member ? [
                'id' => $member->id,
                'display_name' => $member->display_name,
                'verification_status' => $member->verification_status?->value,
            ] : null,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_message_preview' => $this->last_message_preview,
            'unread_count' => $this->unread_count,
            'pinned_at' => $this->pinned_at?->toIso8601String(),
        ];
    }
}
