<?php

namespace App\Http\Resources;

use App\Enums\AnonymousSenderType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatSession */
class AnonymousLinkSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'anonymous_alias' => $this->anonymous_alias,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'sender_type' => $this->member_two_id
                ? AnonymousSenderType::Member->value
                : AnonymousSenderType::Guest->value,
            'messages' => AnonymousLinkMessageResource::collection(
                $this->whenLoaded('messages')
            ),
        ];
    }
}
