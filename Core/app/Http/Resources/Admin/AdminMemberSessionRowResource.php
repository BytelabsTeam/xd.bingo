<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MemberChatInbox */
class AdminMemberSessionRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $session = $this->session;

        return [
            'session_id' => $this->session_id,
            'product_line' => $this->product_line?->value,
            'status' => $session?->status?->value,
            'is_active' => $this->is_active,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'unread_count' => $this->unread_count,
            'pinned_at' => $this->pinned_at?->toIso8601String(),
            'muted_at' => $this->muted_at?->toIso8601String(),
            'started_at' => $session?->started_at?->toIso8601String(),
            'ended_at' => $session?->ended_at?->toIso8601String(),
            'partner' => $this->partner_user_id ? [
                'id' => $this->partner_user_id,
                'display_name' => $this->partner_display_name,
            ] : null,
        ];
    }
}
