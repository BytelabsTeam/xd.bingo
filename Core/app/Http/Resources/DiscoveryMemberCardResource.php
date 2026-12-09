<?php

namespace App\Http\Resources;

use App\Enums\DiscoveryListSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class DiscoveryMemberCardResource extends JsonResource
{
    /**
     * @param  array<string, mixed>|null  $presence
     */
    public function __construct(
        $resource,
        private readonly DiscoveryListSlot|string $slotType = DiscoveryListSlot::Organic,
        private readonly bool $isActiveNow = false,
        private readonly bool $hasChat = false,
        private readonly ?int $chatSessionId = null,
        private readonly ?array $presence = null,
        private readonly bool $liked = false,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $slot = $this->slotType instanceof DiscoveryListSlot
            ? $this->slotType->value
            : $this->slotType;

        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'gender' => $this->gender?->value,
            'birth_date' => $this->birth_date?->toDateString(),
            'verification_status' => $this->verification_status?->value,
            'bio' => $this->bio,
            'self_text' => $this->self_text,
            'desired_text' => $this->desired_text,
            'avatar_path' => $this->avatar_path,
            'own_tags' => $this->when(
                $this->relationLoaded('ownTags'),
                fn () => OwnTagPublicResource::collection($this->ownTags),
            ),
            'photos' => UserProfilePhotoResource::collection(
                $this->whenLoaded('profilePhotos', fn () => $this->profilePhotos, collect()),
            ),
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
                'slug' => $this->province->slug,
            ] : null),
            'city' => $this->whenLoaded('city', fn () => $this->city ? [
                'id' => $this->city->id,
                'province_id' => $this->city->province_id,
                'name' => $this->city->name,
                'slug' => $this->city->slug,
            ] : null),
            'slot_type' => $slot,
            'is_active_now' => $this->isActiveNow,
            'has_chat' => $this->hasChat,
            'chat_session_id' => $this->chatSessionId,
            'presence' => $this->presence,
            'liked' => $this->liked,
        ];
    }
}
