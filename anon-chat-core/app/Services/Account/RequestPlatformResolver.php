<?php

namespace App\Services\Account;

use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Jobs\UpdateActivePlatformJob;
use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Http\Request;

class RequestPlatformResolver
{
    public function __construct(
        private readonly UserPlatformLinkageCache $platformCache,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
    ) {}

    public function resolveFromHeader(Request $request): Platform
    {
        $raw = $request->header('X-Platform');

        if ($raw === null || trim($raw) === '') {
            return Platform::Web;
        }

        $normalized = strtolower(trim($raw));

        $platform = match ($normalized) {
            'web' => Platform::Web,
            'bale' => Platform::Bale,
            'telegram' => Platform::Telegram,
            'rubika' => Platform::Rubika,
            default => null,
        };

        if ($platform === null) {
            throw new BusinessRuleException(
                'Invalid platform.',
                ApiErrorCode::AccountInvalidPlatform,
            );
        }

        return $platform;
    }

    public function applyForUser(User $user, Platform $platform): void
    {
        if ($platform !== Platform::Web) {
            if (! $this->platformCache->isLinked((int) $user->id, $platform)) {
                throw new BusinessRuleException(
                    'This platform is not linked to your account.',
                    ApiErrorCode::AccountPlatformNotLinked,
                );
            }
        }

        if ($user->active_platform === $platform) {
            return;
        }

        $user->active_platform = $platform;
        $this->memberCaches->forgetForUser((int) $user->id);
        UpdateActivePlatformJob::dispatch((int) $user->id, $platform);
    }
}
