<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatMessage */
class AnonymousLinkMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'sender_id' => $this->sender_id,
            'content_type' => $this->content_type->value,
            'body' => $this->body,
            'media_ref' => $this->media_ref,
            'anonymous_alias' => $this->anonymous_alias,
            'seen_at' => $this->seen_at?->toIso8601String(),
            'liked_at' => $this->liked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
