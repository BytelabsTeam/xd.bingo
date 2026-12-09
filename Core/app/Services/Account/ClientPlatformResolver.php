<?php

namespace App\Services\Account;

use App\Enums\Platform;
use App\Services\Integration\IntegrationConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ClientPlatformResolver
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly RequestPlatformResolver $platformResolver,
    ) {}

    public function resolveFromRequest(Request $request): Platform
    {
        $cached = $request->attributes->get('request_platform');

        if ($cached instanceof Platform) {
            return $cached;
        }

        $bearer = $request->bearerToken();

        if ($bearer !== null) {
            $fromSecret = $this->integrationConfig->resolvePlatformFromSecret($bearer);

            if ($fromSecret !== null && $fromSecret !== Platform::Web) {
                return $fromSecret;
            }
        }

        return $this->platformResolver->resolveFromHeader($request);
    }

    public function attachToRequest(Request $request, Platform $platform): void
    {
        $request->attributes->set('request_platform', $platform);
        $this->publishObservabilityContext($platform);
    }

    public function publishObservabilityContext(Platform $platform): void
    {
        Log::shareContext([
            'client_platform' => strtolower($platform->value),
        ]);
    }

    public function metricsLabel(Platform $platform): string
    {
        return strtolower($platform->value);
    }
}
