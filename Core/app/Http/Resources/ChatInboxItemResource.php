<?php

namespace App\Http\Resources;

use App\Enums\ProfileVisibility;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Presence\MemberPresenceResolver;
use App\Support\DeletedAccountLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MemberChatInbox */
class ChatInboxItemResource extends JsonResource
{
    private ?User $viewer = null;

    private ?User $partnerUser = null;

    /** @var array<string, mixed>|null */
    private ?array $presence = null;

    public function forViewer(User $viewer): self
    {
        $this->viewer = $viewer;

        return $this;
    }

    public function withPartner(?User $partner): self
    {
        $this->partnerUser = $partner;

        return $this;
    }

    /**
     * @param  array<string, mixed>|null  $presence
     */
    public function withPresence(?array $presence): self
    {
        $this->presence = $presence;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $viewer = $this->viewer ?? $request->user();
        $viewerId = $viewer?->id;
        $lastMessageIsMine = false;
        $lastMessageReadState = null;

        if ($this->relationLoaded('lastMessage') && $this->lastMessage && $viewerId) {
            $lastMessageIsMine = $this->lastMessage->sender_id === $viewerId;

            if ($lastMessageIsMine && $this->last_message_id) {
                $partnerReadThrough = $this->partner_last_read_message_id ?? 0;
                $lastMessageReadState = $this->last_message_id <= $partnerReadThrough ? 'read' : 'sent';
            }
        }

        $partnerUser = $this->partnerUser;
        if ($partnerUser === null && $this->partner_user_id) {
            $partnerUser = User::query()->find($this->partner_user_id);
        }

        $presence = $this->presence;
        if ($presence === null && $partnerUser && $viewer) {
            $presence = app(MemberPresenceResolver::class)->resolve($partnerUser, $viewer);
        }

        $partnerDisplayName = $this->partner_display_name;
        $partnerAccountStatus = $partnerUser?->account_status?->value;
        $partnerDeleted = DeletedAccountLabel::isDeleted($partnerUser);
        if ($partnerDeleted) {
            $partnerDisplayName = DeletedAccountLabel::displayName();
        }

        $revealed = $this->partner_visibility === ProfileVisibility::Revealed;
        $avatarUrl = ($revealed && ! $partnerDeleted && $partnerUser?->avatar_path)
            ? asset('storage/'.$partnerUser->avatar_path)
            : null;

        $sessionLoaded = $this->relationLoaded('session');
        $session = $sessionLoaded ? $this->session : null;
        $metadata = is_array($session?->metadata) ? $session->metadata : [];

        return [
            'session_id' => $this->session_id,
            'product_line' => $this->product_line->value,
            'status' => $session?->status?->value,
            'ended_at' => $session?->ended_at?->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_message_id' => $this->last_message_id,
            'history_cleared_before_message_id' => $this->history_cleared_before_message_id,
            'last_message_preview' => $this->last_message_preview,
            'unread_count' => (int) $this->unread_count,
            'last_message_is_mine' => $lastMessageIsMine,
            'last_message_read_state' => $lastMessageReadState,
            'last_message_reactions_summary' => $this->last_message_reactions_summary ?? [],
            'partner' => [
                'id' => $this->partner_user_id,
                'display_name' => $partnerDisplayName,
                'visibility' => $this->partner_visibility->value,
                'account_status' => $partnerAccountStatus,
                'gender' => $partnerUser?->gender?->value,
                'avatar_url' => $avatarUrl,
                'presence' => $presence,
            ],
            'is_active' => $this->is_active,
            'is_pinned' => $this->pinned_at !== null,
            'pinned_at' => $this->pinned_at?->toIso8601String(),
            'is_muted' => $this->muted_at !== null,
            'muted_at' => $this->muted_at?->toIso8601String(),
            'matched_via_like' => (bool) ($sessionLoaded ? ($metadata['matched_via_like'] ?? false) : false),
            'unmatched' => (bool) ($sessionLoaded ? (($metadata['unmatched_at'] ?? null) !== null) : false),
            'unmatched_at' => $sessionLoaded ? ($metadata['unmatched_at'] ?? null) : null,
        ];
    }
}
