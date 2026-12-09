<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class VerificationStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->verification_status->value,
            'badge' => $this->verification_status === \App\Enums\VerificationStatus::Verified ? 'verified' : null,
            'rejected_at' => $this->verification_rejected_at?->toIso8601String(),
        ];
    }
}
