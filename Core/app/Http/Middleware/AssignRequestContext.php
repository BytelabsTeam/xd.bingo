<?php

namespace App\Http\Middleware;

use App\Enums\Platform;
use App\Services\Integration\IntegrationConfig;
use App\Support\MemberTokenAbility;
use App\Services\Observability\ExecutionLogContext;
use App\Services\Observability\RequestMetricsContext;
use App\Services\Observability\RouteGroupResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestContext
{
    public function __construct(
        private readonly RouteGroupResolver $routeGroups,
        private readonly IntegrationConfig $integrationConfig,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Request-Id') ?? (string) Str::uuid();
        $request->headers->set('X-Request-Id', $requestId);

        $context = new RequestMetricsContext;
        $context->startedAt = microtime(true);
        app()->instance(RequestMetricsContext::class, $context);

        $routeGroup = $this->routeGroups->resolve($request);
        $request->attributes->set('route_group', $routeGroup);

        $executionContext = ExecutionLogContext::fromHttpRequest($request, $routeGroup);
        app()->instance(ExecutionLogContext::class, $executionContext);

        Log::shareContext([
            'request_id' => $requestId,
            'route_group' => $routeGroup,
            'endpoint' => $routeGroup,
            'scope' => 'http',
            'action' => $executionContext->action,
            'auth_kind' => $this->authKind($request),
        ]);

        return $next($request);
    }

    private function authKind(Request $request): string
    {
        if ($request->is('api/admin/*')) {
            return 'admin';
        }

        $bearer = $request->bearerToken();

        if ($bearer !== null) {
            $integrationPlatform = $this->integrationConfig->resolvePlatformFromSecret($bearer);

            if ($integrationPlatform !== null && $integrationPlatform !== Platform::Web) {
                return 'integration';
            }

            $rawPlatform = $request->header('X-Platform');
            if ($rawPlatform !== null && $rawPlatform !== '' && strtolower(trim($rawPlatform)) !== 'web') {
                return 'sanctum-miniapp';
            }
        }

        if ($request->user()) {
            $token = $request->user()->currentAccessToken();
            if ($token instanceof PersonalAccessToken && $token->name === MemberTokenAbility::BRIDGE_NAME) {
                return 'realtime-bridge';
            }

            return 'sanctum';
        }

        if ($request->header('X-Acting-External-User-Id') || $request->header('X-Acting-User-Id')) {
            return 'integration';
        }

        return 'guest';
    }
}
