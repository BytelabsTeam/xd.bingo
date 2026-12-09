<?php

namespace App\Http\Middleware;

use App\Services\Account\ClientPlatformResolver;
use App\Services\Account\RequestPlatformResolver;
use App\Services\Integration\IntegrationConfig;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestPlatform
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly RequestPlatformResolver $platformResolver,
        private readonly ClientPlatformResolver $clientPlatform,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        $integrationPlatform = $bearer !== null
            ? $this->integrationConfig->resolvePlatformFromSecret($bearer)
            : null;

        if ($integrationPlatform !== null) {
            $this->clientPlatform->attachToRequest($request, $integrationPlatform);

            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $platform = $this->platformResolver->resolveFromHeader($request);
        $this->platformResolver->applyForUser($user, $platform);
        $this->clientPlatform->attachToRequest($request, $platform);

        return $next($request);
    }
}
