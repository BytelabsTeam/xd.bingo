<?php

namespace App\Http\Middleware;

use App\Enums\Platform;
use App\Services\Integration\IntegrationConfig;
use App\Services\Observability\NahsenasMetrics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePlatformIntegration
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $secret = $request->bearerToken();

        if ($secret === null) {
            $this->recordAuth('unknown', 'missing_secret');

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $platform = $this->integrationConfig->resolvePlatformFromSecret($secret);

        if ($platform === null || $platform === Platform::Web) {
            $this->recordAuth('unknown', 'invalid_secret');

            return response()->json(['message' => 'Invalid integration credentials.'], 401);
        }

        $request->attributes->set('integration_platform', $platform);
        $this->recordAuth(strtolower($platform->value), 'ok');

        return $next($request);
    }

    private function recordAuth(string $platform, string $result): void
    {
        if ($this->metrics->enabled()) {
            $this->metrics->incrementIntegrationInboundAuth($platform, $result);
        }
    }
}
