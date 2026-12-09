<?php

namespace App\Services\Auth;

use App\Contracts\Sms\SmsSenderInterface;
use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\AccountLoginResource;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Plan\SubscriptionRewardService;
use App\Services\Settings\ProductSettingsService;
use App\Services\Observability\NahsenasMetrics;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PhoneOtpService
{
    private const OTP_TTL_SECONDS = 180;

    private const MAX_ATTEMPTS = 5;

    private const REGISTRATION_TTL_MINUTES = 10;

    public function __construct(
        private readonly PhoneNormalizer $normalizer,
        private readonly SmsSenderInterface $sms,
        private readonly ProductSettingsService $settings,
        private readonly SubscriptionRewardService $rewards,
        private readonly NahsenasMetrics $metrics,
    ) {}

    /**
     * @return array{expires_at: string, retry_after_seconds: int, debug_code?: string, auto_verify?: bool}
     */
    public function sendCode(string $rawPhone): array
    {
        $phone = $this->normalizer->normalize($rawPhone);

        $existing = PhoneVerification::query()
            ->where('phone', $phone)
            ->where('expires_at', '>', now())
            ->first();

        if ($existing) {
            return $this->buildSendResponse($phone, $existing->expires_at);
        }

        PhoneVerification::query()->where('phone', $phone)->delete();

        $code = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $expiresAt = now()->addSeconds(self::OTP_TTL_SECONDS);

        PhoneVerification::query()->create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => $expiresAt,
            'attempts' => 0,
        ]);

        $this->sms->sendOtp($phone, $code);

        if (! app()->environment('production') || (bool) config('nahsenas.otp_mock')) {
            Cache::put("phone_otp_plain:{$phone}", $code, $expiresAt);
        }

        if ($this->metrics->enabled()) {
            $this->metrics->incrementPhoneOtp('send');
        }

        return $this->buildSendResponse($phone, $expiresAt, $code);
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyCode(string $rawPhone, string $code): array
    {
        $phone = $this->normalizer->normalize($rawPhone);

        $verification = PhoneVerification::query()
            ->where('phone', $phone)
            ->where('expires_at', '>', now())
            ->first();

        if (! $verification) {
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
        Cache::forget("phone_otp_plain:{$phone}");

        if ($this->metrics->enabled()) {
            $this->metrics->incrementPhoneOtp('verify');
        }

        $user = User::findByPhone($phone);

        if ($user) {
            return $this->loginExistingUser($user, $phone)->resolve();
        }

        $registrationToken = Str::random(64);
        Cache::put(
            "phone_registration:{$registrationToken}",
            ['phone' => $phone],
            now()->addMinutes(self::REGISTRATION_TTL_MINUTES),
        );

        return [
            'is_new_user' => true,
            'registration_token' => $registrationToken,
        ];
    }

    public function register(
        string $registrationToken,
        string $displayName,
        Gender $gender,
        string $birthDate,
        ?string $referralCode = null,
    ): AccountLoginResource {
        $payload = Cache::get("phone_registration:{$registrationToken}");

        if (! is_array($payload) || empty($payload['phone'])) {
            throw new BusinessRuleException(
                'Your registration session has expired. Please verify your phone again.',
                ApiErrorCode::AuthRegistrationExpired,
            );
        }

        $phone = $payload['phone'];
        Cache::forget("phone_registration:{$registrationToken}");

        if (User::findByPhone($phone)) {
            throw new BusinessRuleException(
                'An account with this phone number already exists.',
                ApiErrorCode::AuthPhoneExists,
            );
        }

        $user = DB::transaction(function () use ($phone, $displayName, $gender, $birthDate): User {
            $user = User::query()->create([
                'phone' => $phone,
                'display_name' => $displayName,
                'gender' => $gender,
                'birth_date' => $birthDate,
                'active_platform' => Platform::Web,
                'active_platform_at' => now(),
                'last_active_at' => now(),
            ]);

            UserPlatform::query()->create([
                'user_id' => $user->id,
                'platform' => Platform::Web,
                'external_user_id' => $phone,
                'platform_metadata' => [],
                'linked_at' => now(),
                'last_seen_at' => now(),
            ]);

            $this->rewards->grantSignup($user->fresh() ?? $user);

            return $user->fresh(['platforms']);
        });

        if ($referralCode) {
            app(\App\Services\Referral\ReferralService::class)
                ->attachOnRegister($user, $referralCode);
            $user->refresh();
        }

        return $this->issueToken($user);
    }

    private function loginExistingUser(User $user, string $normalizedPhone): AccountLoginResource
    {
        DB::transaction(function () use ($user, $normalizedPhone): void {
            if ($user->phone !== $normalizedPhone) {
                $user->update(['phone' => $normalizedPhone]);
            }

            UserPlatform::query()->updateOrCreate(
                [
                    'platform' => Platform::Web,
                    'external_user_id' => $normalizedPhone,
                ],
                [
                    'user_id' => $user->id,
                    'platform_metadata' => [],
                    'linked_at' => now(),
                    'last_seen_at' => now(),
                ]
            );

            $user->update([
                'active_platform' => Platform::Web,
                'active_platform_at' => now(),
                'last_active_at' => now(),
            ]);
        });

        return $this->issueToken($user->fresh(['platforms']));
    }

    private function issueToken(User $user): AccountLoginResource
    {
        $token = $user->createToken('api')->plainTextToken;

        app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class)
            ->warmProfileAndBootstrapAfterResponse($user);

        return new AccountLoginResource([
            'user' => $user,
            'token' => $token,
        ]);
    }

    private function isMockOtpEnabled(): bool
    {
        return app()->environment('local') || (bool) config('nahsenas.otp_mock');
    }

    /**
     * @return array{expires_at: string, retry_after_seconds: int, debug_code?: string, auto_verify?: bool}
     */
    private function buildSendResponse(string $phone, \DateTimeInterface $expiresAt, ?string $plainCode = null): array
    {
        $expires = $expiresAt instanceof \Carbon\Carbon
            ? $expiresAt
            : \Carbon\Carbon::parse($expiresAt);

        $response = [
            'expires_at' => $expires->toIso8601String(),
            'retry_after_seconds' => max(0, (int) now()->diffInSeconds($expires, false)),
        ];

        if ($this->isMockOtpEnabled()) {
            $debugCode = $plainCode ?? Cache::get("phone_otp_plain:{$phone}");
            if ($debugCode) {
                $response['debug_code'] = $debugCode;

                $user = User::findByPhone($phone);
                if ($user?->is_admin) {
                    $response['auto_verify'] = true;
                }
            }
        }

        return $response;
    }
}
