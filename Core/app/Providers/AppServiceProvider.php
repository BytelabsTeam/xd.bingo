<?php

namespace App\Providers;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\Contracts\Location\GeocodingClientInterface;
use App\Contracts\Matching\RandomQueueEngineInterface;
use App\Contracts\Messaging\MessageDeliveryChannelInterface;
use App\Contracts\Safety\BlockCheckerInterface;
use App\Contracts\Sms\SmsSenderInterface;
use App\Contracts\Verification\KycProviderInterface;
use App\Services\Ai\LogAiRegistrationProvider;
use App\Services\Ai\OpenAiCompatibleCredentials;
use App\Services\Ai\OpenAiRegistrationProvider;
use App\Services\Location\NominatimGeocodingClient;
use App\Services\Location\NullGeocodingClient;
use App\Services\Location\GeocodingDebugRecorder;
use App\Services\Matching\RedisRandomQueueEngine;
use App\Services\Messaging\IntegrationMessageDeliveryChannel;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Safety\SafetyService;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\NullSmsSender;
use App\Services\Verification\MockKycProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MessageDeliveryChannelInterface::class, IntegrationMessageDeliveryChannel::class);
        $this->app->bind(RandomQueueEngineInterface::class, RedisRandomQueueEngine::class);

        $this->app->singleton(PaymentGatewayManager::class);

        $this->app->bind(SmsSenderInterface::class, function () {
            return app()->environment('local') || config('nahsenas.otp_mock')
                ? app(LogSmsSender::class)
                : app(NullSmsSender::class);
        });

        $this->app->bind(BlockCheckerInterface::class, SafetyService::class);
        $this->app->bind(KycProviderInterface::class, MockKycProvider::class);

        $this->app->singleton(AiRegistrationProviderInterface::class, function ($app) {
            $provider = (string) config('nahsenas.ai_provider', 'log');

            Log::info('ai.provider.bind', ['provider' => $provider]);

            return OpenAiCompatibleCredentials::usesLlmProvider($provider)
                ? $app->make(OpenAiRegistrationProvider::class)
                : $app->make(LogAiRegistrationProvider::class);
        });

        $this->app->singleton(GeocodingDebugRecorder::class);

        $this->app->bind(GeocodingClientInterface::class, function ($app) {
            $recorder = $app->make(GeocodingDebugRecorder::class);
            if (! $recorder->geocodingEnabled()) {
                return $app->make(NullGeocodingClient::class);
            }

            return $app->make(NominatimGeocodingClient::class);
        });
    }

    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        config(['sanctum.last_used_at' => false]);

        RateLimiter::for('phone-otp', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            return [];

            return [
                Limit::perMinute(3)->by($request->ip()),
                Limit::perMinute(3)->by('phone:'.$request->input('phone', 'unknown')),
            ];
        });

        RateLimiter::for('anonymous-link', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('ai-onboarding', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            $userId = $request->user()?->id ?? $request->ip();

            return Limit::perMinute(20)->by('ai-onboarding:'.$userId);
        });

        RateLimiter::for('payment-initiate', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            $userId = $request->user()?->id
                ?? $request->header('X-Acting-External-User-Id')
                ?? $request->ip();

            return Limit::perMinute(10)->by('payment-initiate:'.$userId);
        });

        RateLimiter::for('realtime-bridge-token', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            $externalUserId = $request->header('X-Acting-External-User-Id', 'unknown');

            return [
                Limit::perMinute(30)->by($request->ip()),
                Limit::perMinute(30)->by('realtime-bridge:'.$externalUserId),
            ];
        });

        RateLimiter::for('integration-member-token', function (Request $request) {
            if (! config('app.throttle_api', true)) {
                return Limit::none();
            }

            $externalUserId = $request->header('X-Acting-External-User-Id', 'unknown');

            return [
                Limit::perMinute(30)->by($request->ip()),
                Limit::perMinute(30)->by('integration-member-token:'.$externalUserId),
            ];
        });
    }
}
