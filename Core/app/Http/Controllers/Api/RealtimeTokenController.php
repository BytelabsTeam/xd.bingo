<?php

namespace App\Http\Controllers\Api;

use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Http\Resources\RealtimeBridgeTokenResource;
use App\Services\Integration\IntegrationConfig;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Realtime\IntegrationRealtimeTokenService;
use App\Support\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RealtimeTokenController extends Controller
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly IntegrationRealtimeTokenService $tokenService,
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function mint(Request $request): JsonResponse
    {
        $platform = $this->integrationConfig->resolvePlatformFromSecret($request->bearerToken() ?? '');

        if ($platform === null || $platform === Platform::Web) {
            if ($this->metrics->enabled()) {
                $this->metrics->incrementRealtimeBridgeTokenMinted('unknown', 'integration_required');
            }

            return response()->json([
                'message' => 'Platform integration credentials are required.',
                'code' => ApiErrorCode::AuthIntegrationRequired->value,
            ], 403);
        }

        $user = $request->user();
        if ($user === null) {
            if ($this->metrics->enabled()) {
                $this->metrics->incrementRealtimeBridgeTokenMinted(strtolower($platform->value), 'unauthenticated');
            }

            return response()->json([
                'message' => 'Please sign in to continue.',
                'code' => ApiErrorCode::AuthUnauthenticated->value,
            ], 401);
        }

        $payload = $this->tokenService->mint($user);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementRealtimeBridgeTokenMinted(strtolower($platform->value), 'ok');
        }

        return response()->json(new RealtimeBridgeTokenResource($payload));
    }
}
