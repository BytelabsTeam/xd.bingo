<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class ReferralInviteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->id,
            'display_name' => $this->display_name,
            'status' => $this->referral_status?->value,
            'invited_at' => $this->created_at?->toIso8601String(),
            'qualified_at' => $this->referral_qualified_at?->toIso8601String(),
            'rewarded_at' => $this->referral_rewarded_at?->toIso8601String(),
        ];
    }
}
