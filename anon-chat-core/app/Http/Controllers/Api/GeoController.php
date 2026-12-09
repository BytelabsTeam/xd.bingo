<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpsertUserGeoRequest;
use App\Services\Account\RequestPlatformResolver;
use App\Services\Geo\UserGeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GeoController extends Controller
{
    public function __construct(
        private readonly UserGeoService $geo,
        private readonly RequestPlatformResolver $platformResolver,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'geo' => $this->geo->status($request->user())->resolve(),
        ]);
    }

    public function upsert(UpsertUserGeoRequest $request): JsonResponse
    {
        $platform = $this->platformResolver->resolveFromHeader($request);
        $source = strtolower($platform->value);

        return response()->json(
            $this->geo->upsert($request->user(), $request->toDto(), $source),
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        return response()->json($this->geo->clear($request->user()));
    }
}
