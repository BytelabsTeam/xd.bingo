<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LikeResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'like_id' => $this->resource['like_id'],
            'liked_user_id' => $this->resource['liked_user_id'],
            'matched' => $this->resource['matched'],
            'chat_session_id' => $this->resource['chat_session_id'],
            'already_chatting' => (bool) ($this->resource['already_chatting'] ?? false),
            'send_remaining' => $this->resource['send_remaining'] ?? null,
        ];
    }
}
