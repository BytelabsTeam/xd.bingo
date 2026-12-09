<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MemberBlock */
class AnonymousBlockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'sender_key' => $this->blocked_user_id
                ? (string) $this->blocked_user_id
                : $this->blocked_guest_token,
            'blocked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
