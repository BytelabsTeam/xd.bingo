<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'gender' => $this->gender?->value,
            'birth_date' => $this->birth_date?->toDateString(),
            'province_id' => $this->province_id,
            'city_id' => $this->city_id,
            'bio' => $this->bio,
            'avatar_path' => $this->avatar_path,
            'verification_status' => $this->verification_status?->value,
            'active_platform' => $this->active_platform?->value,
            'referral_code' => $this->referral_code,
            'onboarding_completed' => $this->onboarding_completed,
            'onboarding_tag_restart_used_at' => $this->onboarding_tag_restart_used_at?->toIso8601String(),
            'onboarding_tag_restart_available' => (bool) $this->onboarding_completed
                && $this->onboarding_tag_restart_used_at === null,
            'profile_completed' => (bool) $this->profile_completed,
            'profile_completion_version' => $this->profile_completion_version !== null
                ? (int) $this->profile_completion_version
                : null,
            'is_admin' => (bool) $this->is_admin,
            'is_beta' => (bool) $this->is_beta,
            'is_support' => (bool) $this->is_support,
            'platforms' => $this->whenLoaded('platforms', fn () => $this->platforms->map(fn ($p) => [
                'platform' => $p->platform->value,
                'linked_at' => $p->linked_at?->toIso8601String(),
            ])),
        ];
    }
}
