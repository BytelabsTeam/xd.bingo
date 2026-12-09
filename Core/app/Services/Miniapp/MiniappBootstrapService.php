<?php

namespace App\Services\Miniapp;

use App\Http\Resources\CityResource;
use App\Http\Resources\ProvinceResource;
use App\Http\Resources\UserProfilePhotoResource;
use App\Models\User;
use App\Services\Likes\LikeService;
use App\Services\Plan\PlanGateService;
use App\Services\Profile\ProfileResponseCache;
use App\Services\ProfileViews\ProfileViewService;
use App\Services\Realtime\RealtimeConfigBuilder;

class MiniappBootstrapService
{
    public function __construct(
        private readonly PlanGateService $planGate,
        private readonly RealtimeConfigBuilder $realtimeConfig,
        private readonly LikeService $likes,
        private readonly ProfileViewService $profileViews,
        private readonly ProfileResponseCache $profileCache,
        private readonly MiniappBootstrapResponseCache $bootstrapCache,
    ) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $cached = $this->bootstrapCache->get((int) $user->id);
        if ($cached !== null) {
            $cached = array_merge($cached, $this->livePlanSnapshot($user));
            $cached['profile'] = $this->overlayLivePrivilegeFlags(
                is_array($cached['profile'] ?? null) ? $cached['profile'] : [],
                $user,
            );

            return $cached;
        }

        return $this->composeAndStore($user);
    }

    /**
     * @return array<string, mixed>|array<string, int>|int
     */
    public function sliceForUser(User $user, string $slice): mixed
    {
        return match ($slice) {
            'profile' => $this->forUser($user)['profile'],
            'subscription' => $this->livePlanSnapshot($user)['subscription'],
            'entitlements' => $this->livePlanSnapshot($user)['entitlements'],
            'remaining_quotas' => $this->livePlanSnapshot($user)['remaining_quotas'],
            'likes' => $this->forUser($user)['likes'],
            'profile_views' => $this->forUser($user)['profile_views'],
            'realtime' => $this->realtimeConfig->forUser($user),
            default => throw new \InvalidArgumentException("Unknown bootstrap slice: {$slice}"),
        };
    }

    /** @return array<string, mixed> */
    public function warmForUser(User $user): array
    {
        return $this->composeAndStore($user);
    }

    /** @return array<string, mixed> */
    private function composeAndStore(User $user): array
    {
        $payload = array_merge([
            'profile' => $this->slimProfile($user),
            'likes' => [
                'received_count' => $this->likes->receivedCount($user),
            ],
            'profile_views' => [
                'received_count' => $this->profileViews->receivedCount($user),
            ],
            'realtime' => $this->realtimeConfig->forUser($user),
        ], $this->livePlanSnapshot($user));

        $this->bootstrapCache->put((int) $user->id, $payload);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function livePlanSnapshot(User $user): array
    {
        $snapshot = $this->planGate->snapshot($user);

        return [
            'subscription' => $snapshot['subscription'],
            'scheduled' => $snapshot['scheduled'],
            'entitlements' => $snapshot['entitlements'],
            'remaining_quotas' => $snapshot['remaining_quotas'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function slimProfile(User $user): array
    {
        $cached = $this->profileCache->getOwn((int) $user->id);

        if (is_array($cached)) {
            $province = isset($cached['province']) && is_array($cached['province']) ? $cached['province'] : null;
            $city = isset($cached['city']) && is_array($cached['city']) ? $cached['city'] : null;

            return $this->overlayLivePrivilegeFlags([
                'id' => (int) ($cached['id'] ?? $user->id),
                'display_name' => $cached['display_name'] ?? $user->display_name,
                'gender' => $cached['gender'] ?? $user->gender?->value,
                'avatar_path' => $cached['avatar_path'] ?? $user->avatar_path,
                'photos' => $this->resolvePhotos($user, $cached),
                'primary_face_ready' => app(\App\Services\Profile\ProfilePhotoService::class)->hasPrimaryWithFace($user),
                'onboarding_completed' => (bool) ($cached['onboarding_completed'] ?? $user->onboarding_completed),
                'profile_completed' => (bool) ($cached['profile_completed'] ?? $user->profile_completed),
                'profile_completion_version' => isset($cached['profile_completion_version'])
                    ? ($cached['profile_completion_version'] !== null ? (int) $cached['profile_completion_version'] : null)
                    : ($user->profile_completion_version !== null ? (int) $user->profile_completion_version : null),
                'verification_status' => $cached['verification_status'] ?? $user->verification_status?->value,
                'province' => $province,
                'city' => $city,
            ], $user);
        }

        $user->loadMissing(['province', 'city']);

        return $this->overlayLivePrivilegeFlags([
            'id' => (int) $user->id,
            'display_name' => $user->display_name,
            'gender' => $user->gender?->value,
            'avatar_path' => $user->avatar_path,
            'photos' => $this->resolvePhotos($user, null),
            'primary_face_ready' => app(\App\Services\Profile\ProfilePhotoService::class)->hasPrimaryWithFace($user),
            'onboarding_completed' => (bool) $user->onboarding_completed,
            'profile_completed' => (bool) $user->profile_completed,
            'profile_completion_version' => $user->profile_completion_version !== null
                ? (int) $user->profile_completion_version
                : null,
            'verification_status' => $user->verification_status?->value,
            'province' => $user->province
                ? (new ProvinceResource($user->province))->resolve()
                : null,
            'city' => $user->city
                ? (new CityResource($user->city))->resolve()
                : null,
        ], $user);
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    private function overlayLivePrivilegeFlags(array $profile, User $user): array
    {
        $profile['is_admin'] = (bool) $user->is_admin;
        $profile['is_beta'] = (bool) $user->is_beta;
        $profile['break_enabled'] = (bool) $user->break_enabled;
        $profile['boost_expires_at'] = $user->boost_expires_at?->toIso8601String();

        return $profile;
    }

    /**
     * @param  array<string, mixed>|null  $cachedOwnProfile
     * @return list<array<string, mixed>>
     */
    private function resolvePhotos(User $user, ?array $cachedOwnProfile): array
    {
        if (is_array($cachedOwnProfile) && isset($cachedOwnProfile['photos']) && is_array($cachedOwnProfile['photos'])) {
            return array_values(array_filter(
                $cachedOwnProfile['photos'],
                static fn ($row) => is_array($row),
            ));
        }

        $user->loadMissing([
            'profilePhotos' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
        ]);

        /** @var list<array<string, mixed>> $photos */
        $photos = UserProfilePhotoResource::collection($user->profilePhotos)->resolve();

        return $photos;
    }
}
