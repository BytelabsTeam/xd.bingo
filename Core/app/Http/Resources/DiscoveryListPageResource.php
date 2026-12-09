<?php

namespace App\Http\Resources;

use App\Enums\DiscoveryListSlot;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class DiscoveryListPageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Collection<int, User> $members */
        $members = $this->resource['items'];
        /** @var Collection<int, array{user_id: int, slot_type: string, is_active_now?: bool}> $slotByUser */
        $slotByUser = $this->resource['slot_by_user'];
        /** @var array<int, bool> $hasChatByUser */
        $hasChatByUser = $this->resource['has_chat_by_user'] ?? [];
        /** @var array<int, int> $chatSessionByUser */
        $chatSessionByUser = $this->resource['chat_session_by_user'] ?? [];
        /** @var array<int, array<string, mixed>> $presenceByUser */
        $presenceByUser = $this->resource['presence_by_user'] ?? [];
        /** @var array<int, bool> $likedByUser */
        $likedByUser = $this->resource['liked_by_user'] ?? [];

        return [
            'page' => $this->resource['page'],
            'page_size' => $this->resource['page_size'],
            'items' => $members->map(function ($user) use ($slotByUser, $hasChatByUser, $chatSessionByUser, $presenceByUser, $likedByUser): DiscoveryMemberCardResource {
                $slot = $slotByUser->get($user->id);
                $slotType = $slot['slot_type'] ?? DiscoveryListSlot::Organic->value;
                $isActiveNow = $slot['is_active_now'] ?? ($slotType === DiscoveryListSlot::ActiveNow->value);
                $hasChat = $hasChatByUser[$user->id] ?? false;
                $chatSessionId = $chatSessionByUser[$user->id] ?? null;
                $presence = $presenceByUser[$user->id] ?? null;
                $liked = $likedByUser[$user->id] ?? false;

                return new DiscoveryMemberCardResource($user, $slotType, $isActiveNow, $hasChat, $chatSessionId, $presence, $liked);
            })->values(),
            'has_more' => $this->resource['has_more'],
            'charged' => $this->resource['charged'],
            'period_id' => $this->resource['period_id'],
            'expires_at' => $this->resource['expires_at'],
            'exhausted' => (bool) ($this->resource['exhausted'] ?? false),
            'filters' => $this->resource['filters'] ?? null,
        ];
    }
}
