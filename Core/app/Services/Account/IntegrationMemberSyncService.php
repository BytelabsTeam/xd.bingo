<?php

namespace App\Services\Account;

use App\DTO\Integration\IntegrationMemberSyncData;
use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Plan\SubscriptionRewardService;
use App\Services\Referral\ReferralService;
use App\Services\Settings\ProductSettingsService;
use App\Services\Observability\NahsenasMetrics;
use App\Support\DatabaseDeadlockRetry;
use App\Support\DisplayName;
use Illuminate\Support\Facades\DB;

class IntegrationMemberSyncService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly SubscriptionRewardService $rewards,
        private readonly ReferralService $referrals,
        private readonly NahsenasMetrics $metrics,
        private readonly UserPlatformLinkageCache $platformCache,
    ) {}

    public function resolveAndSync(
        Platform $platform,
        string $externalUserId,
        ?IntegrationMemberSyncData $sync = null,
    ): User {
        return DatabaseDeadlockRetry::run(
            fn (): User => DB::transaction(function () use ($platform, $externalUserId, $sync): User {
                $link = UserPlatform::query()
                    ->where('platform', $platform)
                    ->where('external_user_id', $externalUserId)
                    ->lockForUpdate()
                    ->first();

                if ($link) {
                    $this->applySync($link, $sync, isRegister: false);

                    $user = $link->user;
                    // Do not bump last_active_at here — bot/server memberRequests
                    // (e.g. push notification profile lookups) must not look like real activity.
                    $user->update([
                        'active_platform' => $platform,
                        'active_platform_at' => now(),
                    ]);

                    if ($this->metrics->enabled()) {
                        $this->metrics->incrementIntegrationMemberSync(
                            strtolower($platform->value),
                            'synced',
                        );
                    }

                    $this->platformCache->forget((int) $user->id);
                    app(MemberReadModelCacheInvalidator::class)->forgetForUser((int) $user->id);

                    return $user->fresh(['platforms']);
                }

                $user = User::query()->create([
                    'display_name' => null,
                    'active_platform' => $platform,
                    'active_platform_at' => now(),
                    'last_active_at' => now(),
                ]);

                $this->rewards->grantSignup($user->fresh() ?? $user);

                $link = UserPlatform::query()->create([
                    'user_id' => $user->id,
                    'platform' => $platform,
                    'external_user_id' => $externalUserId,
                    'linked_at' => now(),
                    'last_seen_at' => now(),
                ]);

                $this->applySync($link, $sync, isRegister: true);
                $this->mergeSnapshotIntoUserOnRegister($user->fresh(), $sync);
                $this->referrals->attachOnRegister($user->fresh(), $sync?->referralCode);

                if ($this->metrics->enabled()) {
                    $this->metrics->incrementIntegrationMemberSync(
                        strtolower($platform->value),
                        'registered',
                    );
                }

                $this->platformCache->forget((int) $user->id);

                return $user->fresh(['platforms']);
            }),
        );
    }

    public function resolveByInternalId(int $userId, Platform $platform, ?IntegrationMemberSyncData $sync = null): User
    {
        return DatabaseDeadlockRetry::run(
            fn (): User => DB::transaction(function () use ($userId, $platform, $sync): User {
                $user = User::query()->findOrFail($userId);

                $link = UserPlatform::query()
                    ->where('user_id', $user->id)
                    ->where('platform', $platform)
                    ->lockForUpdate()
                    ->first();

                if (! $link) {
                    throw new \InvalidArgumentException('User is not linked to this platform.');
                }

                $this->applySync($link, $sync, isRegister: false);
                $user->update([
                    'active_platform' => $platform,
                    'active_platform_at' => now(),
                ]);

                $this->platformCache->forget((int) $user->id);

                return $user->fresh(['platforms']);
            }),
        );
    }

    private function applySync(UserPlatform $link, ?IntegrationMemberSyncData $sync, bool $isRegister): void
    {
        if ($sync === null) {
            $link->update(['last_seen_at' => now()]);

            return;
        }

        $snapshot = $sync->profileSnapshot ?? [];
        $updates = [
            'last_seen_at' => now(),
        ];

        if (isset($snapshot['display_name'])) {
            $updates['platform_display_name'] = $snapshot['display_name'];
        }

        if (isset($snapshot['avatar_ref'])) {
            $updates['platform_avatar_ref'] = $snapshot['avatar_ref'];
        }

        if ($snapshot !== []) {
            $updates['profile_snapshot'] = array_merge($link->profile_snapshot ?? [], $snapshot);
        }

        if ($sync->metadata !== null) {
            $updates['platform_metadata'] = array_merge($link->platform_metadata ?? [], $sync->metadata);
        }

        $link->update($updates);
    }

    private function mergeSnapshotIntoUserOnRegister(User $user, ?IntegrationMemberSyncData $sync): void
    {
        if ($sync?->profileSnapshot === null) {
            return;
        }

        $snapshot = $sync->profileSnapshot;
        $userUpdates = [];

        if (isset($snapshot['display_name']) && $user->display_name === null) {
            $displayName = is_string($snapshot['display_name']) ? trim($snapshot['display_name']) : '';
            if (DisplayName::isValid($displayName)) {
                $userUpdates['display_name'] = $displayName;
            }
        }

        if (isset($snapshot['gender']) && $user->gender === null) {
            $userUpdates['gender'] = Gender::tryFrom((string) $snapshot['gender']);
        }

        if (isset($snapshot['birth_date']) && $user->birth_date === null) {
            $userUpdates['birth_date'] = $snapshot['birth_date'];
        }

        if (isset($snapshot['bio']) && $user->bio === null) {
            $userUpdates['bio'] = $snapshot['bio'];
        }

        if (isset($snapshot['avatar_ref']) && $user->avatar_path === null) {
            $userUpdates['avatar_path'] = $snapshot['avatar_ref'];
        }

        if ($userUpdates !== []) {
            $user->update($userUpdates);
        }
    }
}
