<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\MemberBlock */
class BlockedMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->blocked_user_id,
            'display_name' => $this->blockedUser?->display_name,
            'scope' => $this->scope->value,
            'blocked_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
