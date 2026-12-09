<?php

namespace App\Http\Middleware;

use App\DTO\Integration\IntegrationMemberSyncData;
use App\Enums\Platform;
use App\Models\User;
use App\Services\Account\IntegrationMemberSyncService;
use App\Services\Auth\SanctumTokenResolver;
use App\Services\Integration\IntegrationConfig;
use App\Services\Observability\NahsenasMetrics;
use App\Support\ApiErrorCode;
use App\Support\MemberRequestAttributes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMember
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly IntegrationMemberSyncService $memberSync,
        private readonly NahsenasMetrics $metrics,
        private readonly SanctumTokenResolver $tokenResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get(MemberRequestAttributes::REALTIME_RPC) === true) {
            $rpcUser = Auth::user() ?? Auth::guard('sanctum')->user();
            if ($rpcUser instanceof User) {
                Auth::setUser($rpcUser);
                $request->setUserResolver(static fn () => $rpcUser);

                return $next($request);
            }
        }

        if ($user = $this->resolveSanctumUser($request)) {
            Auth::setUser($user);
            $request->setUserResolver(static fn () => $user);
            $this->attachResolvedToken($request, $user);

            return $next($request);
        }

        if ($user = $this->resolveIntegrationUser($request)) {
            Auth::setUser($user);
            $request->setUserResolver(static fn () => $user);

            return $next($request);
        }

        return response()->json([
            'message' => 'Please sign in to continue.',
            'code' => ApiErrorCode::AuthUnauthenticated->value,
        ], 401);
    }

    private function resolveSanctumUser(Request $request): ?User
    {
        $token = $request->bearerToken();

        if ($token !== null) {
            if ($this->integrationConfig->resolvePlatformFromSecret($token) !== null) {
                return null;
            }

            return $this->tokenResolver->resolve($token);
        }

        $guardUser = Auth::guard('sanctum')->user();

        return $guardUser instanceof User ? $guardUser : null;
    }

    private function attachResolvedToken(Request $request, User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $request->attributes->set(MemberRequestAttributes::PERSONAL_ACCESS_TOKEN, $token);
        }
    }

    private function resolveIntegrationUser(Request $request): ?User
    {
        $secret = $request->bearerToken();

        if ($secret === null) {
            return null;
        }

        $platform = $this->integrationConfig->resolvePlatformFromSecret($secret);

        if ($platform === null || $platform === Platform::Web) {
            if ($this->metrics->enabled()) {
                $this->metrics->incrementIntegrationInboundAuth('unknown', 'invalid_secret');
            }

            return null;
        }

        $sync = IntegrationMemberSyncData::fromArray(
            $request->input('member_sync') ?? $request->json('member_sync')
        );

        $actingUserId = $request->header('X-Acting-User-Id');
        if ($actingUserId !== null && $actingUserId !== '') {
            return $this->memberSync->resolveByInternalId((int) $actingUserId, $platform, $sync);
        }

        $externalUserId = $request->header('X-Acting-External-User-Id');

        if ($externalUserId === null || $externalUserId === '') {
            if ($this->metrics->enabled()) {
                $this->metrics->incrementIntegrationInboundAuth(strtolower($platform->value), 'missing_user');
            }

            return null;
        }

        if ($this->metrics->enabled()) {
            $this->metrics->incrementIntegrationInboundAuth(strtolower($platform->value), 'ok');
        }

        return $this->memberSync->resolveAndSync($platform, $externalUserId, $sync);
    }
}
