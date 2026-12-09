<?php

namespace App\Http\Middleware;

use App\Services\Integration\IntegrationConfig;
use App\Support\ApiErrorCode;
use App\Support\MemberRequestAttributes;
use App\Support\MemberTokenAbility;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberApiTokenScope
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get(MemberRequestAttributes::REALTIME_RPC) === true) {
            return $next($request);
        }

        $token = $this->resolvePersonalAccessToken($request);

        if ($token === null || ! $this->isBridgeToken($token)) {
            return $next($request);
        }

        if ($this->isAllowedRealtimeRoute($request)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'This token cannot access this endpoint.',
            'code' => ApiErrorCode::AuthInsufficientTokenScope->value,
        ], 403);
    }

    private function resolvePersonalAccessToken(Request $request): ?PersonalAccessToken
    {
        $attached = $request->attributes->get(MemberRequestAttributes::PERSONAL_ACCESS_TOKEN);

        if ($attached instanceof PersonalAccessToken) {
            return $attached;
        }

        $current = $request->user()?->currentAccessToken();
        if ($current instanceof PersonalAccessToken) {
            return $current;
        }

        return null;
    }

    private function isBridgeToken(PersonalAccessToken $token): bool
    {
        if ($token->name === MemberTokenAbility::BRIDGE_NAME) {
            return true;
        }

        return $token->can(MemberTokenAbility::REALTIME_CONNECT) && ! $token->can('*');
    }

    private function isAllowedRealtimeRoute(Request $request): bool
    {
        return $request->is('api/realtime/config')
            || $request->is('api/broadcasting/auth');
    }
}
