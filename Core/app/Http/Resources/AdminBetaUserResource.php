<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminBetaUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'verification_status' => $this->verification_status?->value,
            'account_status' => $this->account_status?->value,
            'is_beta' => (bool) $this->is_beta,
            'platforms' => $this->whenLoaded('platforms', fn () => $this->platforms->map(fn ($p) => [
                'platform' => $p->platform->value,
                'external_user_id' => $p->external_user_id,
            ])->values()->all()),
        ];
    }
}
