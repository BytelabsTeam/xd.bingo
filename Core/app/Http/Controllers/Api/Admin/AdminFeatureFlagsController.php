<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminUpdateFeaturesRequest;
use App\Http\Requests\Api\Admin\AdminUpdateGamesFlagsRequest;
use App\Services\Admin\AdminFeatureFlagsService;
use Illuminate\Http\JsonResponse;

class AdminFeatureFlagsController extends Controller
{
    public function __construct(
        private readonly AdminFeatureFlagsService $featureFlags,
    ) {}

    public function getFeatures(): JsonResponse
    {
        return response()->json($this->featureFlags->getFeatures());
    }

    public function updateFeatures(AdminUpdateFeaturesRequest $request): JsonResponse
    {
        return response()->json(
            $this->featureFlags->updateFeatures($request->validated('features', [])),
        );
    }

    public function getGames(): JsonResponse
    {
        return response()->json($this->featureFlags->getGames());
    }

    public function updateGames(AdminUpdateGamesFlagsRequest $request): JsonResponse
    {
        return response()->json(
            $this->featureFlags->updateGames($request->validated('games', [])),
        );
    }
}
