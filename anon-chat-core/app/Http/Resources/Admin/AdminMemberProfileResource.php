<?php

namespace App\Http\Resources\Admin;

use App\Enums\TagAssignmentType;
use App\Http\Resources\UserMoreInfoResource;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Geo\UserGeoService;
use App\Services\Tags\TagAssignmentService;
use App\Support\AdminPhoneMask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class AdminMemberProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'phone' => AdminPhoneMask::mask($this->phone),
            'email' => $this->email,
            'gender' => $this->gender?->value,
            'looking_for' => $this->looking_for?->value,
            'birth_date' => $this->birth_date?->toDateString(),
            'height' => $this->height,
            'more_info' => UserMoreInfoResource::fromUser($this->resource),
            'province' => $this->whenLoaded('province', fn () => $this->province ? [
                'id' => $this->province->id,
                'name' => $this->province->name,
            ] : null),
            'city' => $this->whenLoaded('city', fn () => $this->city ? [
                'id' => $this->city->id,
                'name' => $this->city->name,
            ] : null),
            'bio' => $this->bio,
            'avatar_path' => $this->avatar_path,
            'avatar_url' => $this->avatar_path ? '/storage/'.$this->avatar_path : null,
            'photos' => AdminUserProfilePhotoResource::collection(
                $this->whenLoaded('profilePhotos', fn () => $this->profilePhotos, collect()),
            ),
            'tags' => $this->when(
                $this->relationLoaded('tags'),
                function () {
                    $tags = app(TagAssignmentService::class);

                    return [
                        'self' => AdminMemberTagResource::collection(
                            $tags->forUserCollectable($this->resource, TagAssignmentType::Self),
                        ),
                        'desired' => AdminMemberTagResource::collection(
                            $tags->forUserCollectable($this->resource, TagAssignmentType::Desired),
                        ),
                        'behavior' => AdminMemberTagResource::collection(
                            $tags->behaviorTagsForUser($this->resource),
                        ),
                    ];
                },
            ),
            'own_tags' => $this->when(
                $this->relationLoaded('ownTags'),
                fn () => \App\Http\Resources\OwnTagResource::collection($this->ownTags),
            ),
            'tag_coverage' => $this->when(
                $this->relationLoaded('tags'),
                fn () => app(AiOnboardingRequirementsService::class)->computeTagCoverage($this->resource),
            ),
            'verification_status' => $this->verification_status?->value,
            'verification_rejected_at' => $this->verification_rejected_at?->toIso8601String(),
            'active_platform' => $this->active_platform?->value,
            'active_platform_at' => $this->active_platform_at?->toIso8601String(),
            'referral_code' => $this->referral_code,
            'referral_status' => $this->referral_status?->value,
            'referral_qualified_at' => $this->referral_qualified_at?->toIso8601String(),
            'referral_rewarded_at' => $this->referral_rewarded_at?->toIso8601String(),
            'referred_by' => $this->whenLoaded('referrer', fn () => $this->referrer ? [
                'id' => $this->referrer->id,
                'display_name' => $this->referrer->display_name,
                'referral_code' => $this->referrer->referral_code,
            ] : null),
            'anonymous_link_slug' => $this->anonymous_link_slug,
            'profile_hidden' => $this->profile_hidden,
            'has_face_in_profile' => (bool) $this->has_face_in_profile,
            'onboarding_completed' => $this->onboarding_completed,
            'has_geo' => $this->relationLoaded('geo')
                ? (bool) $this->geo?->hasActiveCoordinates()
                : false,
            'geo' => $this->when(
                $this->relationLoaded('geo'),
                function () {
                    $geo = $this->geo;
                    if ($geo === null) {
                        return null;
                    }

                    return [
                        'is_active' => (bool) $geo->is_active,
                        'updated_at' => $geo->updated_at?->toIso8601String(),
                        'source' => $geo->source,
                        'stale' => app(UserGeoService::class)->isStale($geo),
                    ];
                },
            ),
            'last_active_at' => $this->last_active_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
