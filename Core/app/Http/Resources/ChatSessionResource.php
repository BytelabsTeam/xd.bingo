<?php

namespace App\Http\Resources;

use App\Enums\ProfileVisibility;
use App\Models\User;
use App\Services\Chat\ChatPartnerVisibilityResolver;
use App\Services\DirectChat\DirectChatGateService;
use App\Services\Presence\MemberPresenceResolver;
use App\Support\DeletedAccountLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatSession */
class ChatSessionResource extends JsonResource
{
    public function __construct($resource, private readonly ?User $viewer = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $viewer = $this->viewer ?? $request->user();
        $partner = null;

        if ($viewer) {
            $resolved = app(ChatPartnerVisibilityResolver::class)->resolve($this->resource, $viewer);
            $partnerUser = $resolved['partner_user_id']
                ? User::query()->find($resolved['partner_user_id'])
                : null;
            $partnerDeleted = DeletedAccountLabel::isDeleted($partnerUser);
            $revealed = $resolved['visibility'] === ProfileVisibility::Revealed;
            $avatarUrl = ($revealed && ! $partnerDeleted && $partnerUser?->avatar_path)
                ? asset('storage/'.$partnerUser->avatar_path)
                : null;
            $partner = [
                'id' => $resolved['partner_user_id'],
                'display_name' => $resolved['display_name'],
                'visibility' => $resolved['visibility']->value,
                'account_status' => $resolved['account_status'] ?? null,
                'gender' => $partnerUser?->gender?->value,
                'avatar_url' => $avatarUrl,
                'presence' => $partnerUser
                    ? app(MemberPresenceResolver::class)->resolve($partnerUser, $viewer)
                    : null,
            ];
        }

        return [
            'id' => $this->id,
            'product_line' => $this->product_line->value,
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'partner' => $partner,
            'matched_via_like' => (bool) (($this->metadata['matched_via_like'] ?? false)),
            'unmatched' => ($this->metadata['unmatched_at'] ?? null) !== null,
            'unmatched_at' => $this->metadata['unmatched_at'] ?? null,
            'direct_chat_gate' => app(DirectChatGateService::class)->resourcePayload($this->resource, $viewer),
        ];
    }
}
