<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MemberLike */
class AdminMemberLikeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = $request->route('user');
        $memberId = $member instanceof User ? $member->id : (int) $member;
        $isSent = $this->liker_id === $memberId;
        $counterparty = $isSent
            ? ($this->relationLoaded('liked') ? $this->liked : null)
            : ($this->relationLoaded('liker') ? $this->liker : null);

        $unlocked = $this->unlocked_at !== null;
        $unlockKind = null;
        if ($unlocked) {
            $unlockKind = $this->matched_at !== null ? 'free_match' : 'unlocked';
        }

        return [
            'id' => $this->id,
            'direction' => $isSent ? 'sent' : 'received',
            'counterparty' => $counterparty ? [
                'id' => $counterparty->id,
                'display_name' => $counterparty->display_name,
            ] : null,
            'unlocked' => $unlocked,
            'unlock_kind' => $unlockKind,
            'matched' => $this->matched_at !== null,
            'chat_session_id' => $this->chat_session_id,
            'created_at' => $this->created_at?->toIso8601String(),
            'unlocked_at' => $this->unlocked_at?->toIso8601String(),
            'matched_at' => $this->matched_at?->toIso8601String(),
        ];
    }
}
