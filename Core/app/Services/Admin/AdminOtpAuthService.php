<?php

namespace App\Services\Admin;

use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AdminLoginResource;
use App\Models\AdminLoginVerification;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminOtpAuthService
{
    private const OTP_TTL_SECONDS = 180;

    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly IntegrationEventDispatcher $events,
    ) {}

    /**
     * @return array{expires_at: string, retry_after_seconds: int, debug_code?: string}
     */
    public function send(string $externalUserId, Platform $platform = Platform::Telegram): array
    {
        $externalUserId = trim($externalUserId);
        $link = $this->resolveAdminPlatformLink($externalUserId, $platform);
        $user = $link->user;

        $existing = AdminLoginVerification::query()
            ->where('user_id', $user->id)
            ->where('expires_at', '>', now())
            ->first();

        if ($existing !== null) {
            return $this->buildSendResponse($user->id, $existing->expires_at);
        }

        AdminLoginVerification::query()->where('user_id', $user->id)->delete();

        $code = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $expiresAt = now()->addSeconds(self::OTP_TTL_SECONDS);

        AdminLoginVerification::query()->create([
            'user_id' => $user->id,
            'external_user_id' => $link->external_user_id,
            'platform' => $link->platform,
            'code_hash' => Hash::make($code),
            'expires_at' => $expiresAt,
            'attempts' => 0,
        ]);

        $this->events->dispatchWebhookToLink(
            $link->platform,
            $link->external_user_id,
            MemberEventType::AdminLoginOtp,
            [
                'code' => $code,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
        );

        if ($this->isMockOtpEnabled()) {
            Cache::put("admin_otp_plain:{$user->id}", $code, $expiresAt);
        }

        return $this->buildSendResponse($user->id, $expiresAt, $code);
    }

    public function verify(
        string $externalUserId,
        string $code,
        Platform $platform = Platform::Telegram,
    ): AdminLoginResource {
        $externalUserId = trim($externalUserId);
        $link = $this->resolveAdminPlatformLink($externalUserId, $platform);
        $user = $link->user;

        $verification = AdminLoginVerification::query()
            ->where('user_id', $user->id)
            ->where('expires_at', '>', now())
            ->first();

        if ($verification === null) {
            throw new BusinessRuleException(
                'Your verification code has expired. Please request a new one.',
                ApiErrorCode::AuthVerificationCodeExpired,
            );
        }

        if ($verification->attempts >= self::MAX_ATTEMPTS) {
            throw new BusinessRuleException(
                'Too many incorrect attempts. Please request a new code.',
                ApiErrorCode::AuthTooManyVerificationAttempts,
            );
        }

        if (! Hash::check($code, $verification->code_hash)) {
            $verification->increment('attempts');
            throw ValidationException::withMessages([
                'code' => [__('validation.invalid_verification_code')],
            ]);
        }

        $verification->delete();
        Cache::forget("admin_otp_plain:{$user->id}");

        $token = $user->createToken('admin-api')->plainTextToken;

        return new AdminLoginResource([
            'token' => $token,
            'admin' => $user,
        ]);
    }

    private function resolveAdminPlatformLink(string $externalUserId, Platform $platform): UserPlatform
    {
        if ($externalUserId === '' || $platform === Platform::Web) {
            throw new BusinessRuleException(
                'Admin login was not found for this platform user id.',
                ApiErrorCode::AuthAdminLoginNotFound,
            );
        }

        $link = UserPlatform::query()
            ->with('user')
            ->where('platform', $platform)
            ->where('external_user_id', $externalUserId)
            ->first();

        if ($link === null || $link->user === null || ! $link->user->is_admin) {
            throw new BusinessRuleException(
                'Admin login was not found for this platform user id.',
                ApiErrorCode::AuthAdminLoginNotFound,
            );
        }

        return $link;
    }

    private function isMockOtpEnabled(): bool
    {
        return app()->environment('local') || (bool) config('nahsenas.otp_mock');
    }

    /**
     * @return array{expires_at: string, retry_after_seconds: int, debug_code?: string}
     */
    private function buildSendResponse(int $userId, \DateTimeInterface $expiresAt, ?string $plainCode = null): array
    {
        $expires = $expiresAt instanceof \Carbon\Carbon
            ? $expiresAt
            : \Carbon\Carbon::parse($expiresAt);

        $response = [
            'expires_at' => $expires->toIso8601String(),
            'retry_after_seconds' => max(0, (int) now()->diffInSeconds($expires, false)),
        ];

        if ($this->isMockOtpEnabled()) {
            $debugCode = $plainCode ?? Cache::get("admin_otp_plain:{$userId}");
            if ($debugCode) {
                $response['debug_code'] = $debugCode;
            }
        }

        return $response;
    }
}
