<?php

namespace App\Http\Resources;

use App\Enums\PublicProfileContext;
use App\Models\MemberLike;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LikeReceivedItemResource extends JsonResource
{
    public function __construct(
        private readonly MemberLike $like,
        private readonly PublicProfileResource $profile,
    ) {
        parent::__construct($like);
    }

    public function toArray(Request $request): array
    {
        $unlocked = $this->like->isUnlocked();
        $context = $unlocked
            ? PublicProfileContext::LikeUnlocked
            : PublicProfileContext::LikeReceived;

        return [
            'like_id' => $this->like->id,
            'unlocked' => $unlocked,
            'matched' => $this->like->isMatched(),
            'created_at' => $this->like->created_at?->toIso8601String(),
            'unlocked_at' => $this->like->unlocked_at?->toIso8601String(),
            'chat_session_id' => $this->like->chat_session_id,
            'has_direct_chat' => $this->like->chat_session_id !== null,
            'context' => $context->value,
            'profile' => $this->profile,
        ];
    }
}
