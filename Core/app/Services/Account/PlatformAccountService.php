<?php

namespace App\Services\Account;

use App\DTO\Integration\IntegrationMemberSyncData;
use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\AccountLoginResource;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use Illuminate\Support\Facades\DB;

class PlatformAccountService
{
    public function __construct(
        private readonly IntegrationMemberSyncService $memberSync,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
    ) {}

    /**
     * Local/dev Web bootstrap only. Production Web uses phone OTP.
     */
    public function loginWeb(
        string $externalUserId,
        ?string $displayNameHint = null,
        array $metadata = [],
    ): AccountLoginResource {
        $sync = new IntegrationMemberSyncData(
            profileSnapshot: array_filter([
                'display_name' => $displayNameHint,
            ]),
            metadata: $metadata !== [] ? $metadata : null,
        );

        $user = $this->memberSync->resolveAndSync(Platform::Web, $externalUserId, $sync);
        $token = $user->createToken('api')->plainTextToken;

        app(MiniappBootstrapCacheInvalidator::class)->warmProfileAndBootstrapAfterResponse($user);

        return new AccountLoginResource([
            'user' => $user->load(['platforms']),
            'token' => $token,
        ]);
    }

    public function setActivePlatform(User $user, Platform $platform): User
    {
        $linked = UserPlatform::query()
            ->where('user_id', $user->id)
            ->where('platform', $platform)
            ->exists();

        if (! $linked) {
            throw new BusinessRuleException(
                'This platform is not linked to your account.',
                ApiErrorCode::AccountPlatformNotLinked,
            );
        }

        $user->update([
            'active_platform' => $platform,
            'active_platform_at' => now(),
        ]);

        $this->memberCaches->forgetForUser((int) $user->id);

        return $user->fresh();
    }

    public function linkPlatform(User $user, Platform $platform, string $externalUserId, array $metadata = []): User
    {
        DB::transaction(function () use ($user, $platform, $externalUserId, $metadata): void {
            UserPlatform::query()->updateOrCreate(
                [
                    'platform' => $platform,
                    'external_user_id' => $externalUserId,
                ],
                [
                    'user_id' => $user->id,
                    'platform_metadata' => $metadata,
                    'linked_at' => now(),
                    'last_seen_at' => now(),
                ]
            );
        });

        app(UserPlatformLinkageCache::class)->forget((int) $user->id);
        $this->memberCaches->forgetForUser((int) $user->id);

        return $user->fresh(['platforms']);
    }

    public function platformSync(
        Platform $platform,
        string $externalUserId,
        ?IntegrationMemberSyncData $sync,
    ): User {
        return $this->memberSync->resolveAndSync($platform, $externalUserId, $sync);
    }
}
