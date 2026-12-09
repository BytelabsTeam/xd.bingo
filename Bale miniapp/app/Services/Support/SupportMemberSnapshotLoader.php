<?php

namespace App\Services\Support;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\PlansClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;
use Illuminate\Support\Facades\Log;

/**
 * Best-effort Core lookup used to enrich support tickets for admins.
 */
class SupportMemberSnapshotLoader
{
    public function __construct(
        private readonly AccountClientInterface $account,
        private readonly ProfileClientInterface $profile,
        private readonly PlansClientInterface $plans,
        private readonly MemberResponseMapper $mapper,
    ) {}

    /**
     * @return array{
     *     core_user_id: int|null,
     *     plan_name: string|null,
     *     display_name: string|null,
     *     gender_label: string|null,
     *     age: int|null,
     *     province: string|null,
     *     city: string|null,
     *     is_verified: bool|null,
     *     onboarding_completed: bool|null
     * }
     */
    public function load(string $externalUserId): array
    {
        $empty = [
            'core_user_id' => null,
            'plan_name' => null,
            'display_name' => null,
            'gender_label' => null,
            'age' => null,
            'province' => null,
            'city' => null,
            'is_verified' => null,
            'onboarding_completed' => null,
        ];

        $me = [];
        try {
            $me = $this->account->me($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('support_member_me_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }

        $profilePayload = [];
        try {
            $profilePayload = $this->profile->getProfile($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('support_member_profile_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }

        $profile = is_array($profilePayload['profile'] ?? null)
            ? $profilePayload['profile']
            : $profilePayload;

        if (! is_array($profile)) {
            $profile = [];
        }

        $mapped = $profile !== []
            ? $this->mapper->mapOwnProfile($profile)
            : [];

        $planName = null;
        try {
            $plansMe = $this->plans->getMe($externalUserId);
            $name = $plansMe['subscription']['plan']['name']
                ?? $plansMe['subscription']['plan']['code']
                ?? null;
            if (is_string($name) && $name !== '') {
                $planName = $name;
            }
        } catch (\Throwable $e) {
            Log::warning('support_member_plans_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }

        $province = $mapped['province']['name'] ?? null;
        $city = $mapped['city']['name'] ?? null;

        return [
            'core_user_id' => isset($me['id']) ? (int) $me['id'] : (($mapped['user_id'] ?? 0) > 0 ? (int) $mapped['user_id'] : null),
            'plan_name' => $planName,
            'display_name' => ($mapped['display_name'] ?? '') !== '' ? (string) $mapped['display_name'] : null,
            'gender_label' => $mapped['gender_label'] ?? null,
            'age' => isset($mapped['age']) ? (int) $mapped['age'] : null,
            'province' => is_string($province) && $province !== '' ? $province : null,
            'city' => is_string($city) && $city !== '' ? $city : null,
            'is_verified' => array_key_exists('is_verified', $mapped) ? (bool) $mapped['is_verified'] : null,
            'onboarding_completed' => array_key_exists('onboarding_completed', $me)
                ? (bool) $me['onboarding_completed']
                : (array_key_exists('is_complete', $mapped) ? (bool) $mapped['is_complete'] : null),
        ] + $empty;
    }
}
