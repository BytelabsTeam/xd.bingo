<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'gender' => $this->gender?->value,
            'looking_for' => $this->looking_for?->value,
            'birth_date' => $this->birth_date?->toDateString(),
            'height' => $this->height,
            'more_info' => UserMoreInfoResource::fromUser($this->resource),
            'province' => $this->whenLoaded('province', fn () => new ProvinceResource($this->province)),
            'city' => $this->whenLoaded('city', fn () => new CityResource($this->city)),
            'bio' => $this->bio,
            'self_text' => $this->self_text,
            'desired_text' => $this->desired_text,
            'avatar_path' => $this->avatar_path,
            'photos' => UserProfilePhotoResource::collection(
                $this->whenLoaded('profilePhotos', fn () => $this->profilePhotos, collect()),
            ),
            'primary_face_ready' => app(\App\Services\Profile\ProfilePhotoService::class)->hasPrimaryWithFace($this->resource),
            'own_tags' => $this->when(
                $this->relationLoaded('ownTags'),
                fn () => OwnTagResource::collection($this->ownTags),
            ),
            'desired_tags' => $this->when(
                $this->relationLoaded('desiredTags'),
                fn () => OwnTagResource::collection($this->desiredTags),
            ),
            'own_tags_max_per_user' => app(\App\Services\OwnTags\OwnTagAssignmentService::class)->maxPerUser(),
            'verification_status' => $this->verification_status?->value,
            'onboarding_completed' => $this->onboarding_completed,
            'onboarding_tag_restart_used_at' => $this->onboarding_tag_restart_used_at?->toIso8601String(),
            'onboarding_tag_restart_available' => (bool) $this->onboarding_completed
                && $this->onboarding_tag_restart_used_at === null,
            'is_admin' => (bool) $this->is_admin,
            'is_beta' => (bool) $this->is_beta,
            'break_enabled' => (bool) $this->break_enabled,
            'boost_expires_at' => $this->boost_expires_at?->toIso8601String(),
            'profile_completed' => (bool) $this->profile_completed,
            'profile_completion_version' => $this->profile_completion_version !== null
                ? (int) $this->profile_completion_version
                : null,
        ];
    }
}
