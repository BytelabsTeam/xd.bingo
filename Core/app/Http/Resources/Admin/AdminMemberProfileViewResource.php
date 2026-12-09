<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MemberProfileView */
class AdminMemberProfileViewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = $request->route('user');
        $memberId = $member instanceof User ? $member->id : (int) $member;
        $isSent = $this->viewer_id === $memberId;
        $counterparty = $isSent
            ? ($this->relationLoaded('viewed') ? $this->viewed : null)
            : ($this->relationLoaded('viewer') ? $this->viewer : null);

        $unlocked = $this->unlocked_at !== null;
        $unlockKind = $unlocked ? 'unlocked' : null;

        return [
            'id' => $this->id,
            'direction' => $isSent ? 'sent' : 'received',
            'counterparty' => $counterparty ? [
                'id' => $counterparty->id,
                'display_name' => $counterparty->display_name,
            ] : null,
            'unlocked' => $unlocked,
            'unlock_kind' => $unlockKind,
            'chat_session_id' => $this->chat_session_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'last_viewed_at' => $this->last_viewed_at?->toIso8601String(),
            'unlocked_at' => $this->unlocked_at?->toIso8601String(),
        ];
    }
}
