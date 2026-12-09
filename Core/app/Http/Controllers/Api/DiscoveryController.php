<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DiscoveryExhaustedRequest;
use App\Http\Requests\Api\DiscoveryFiltersUpdateRequest;
use App\Http\Requests\Api\DiscoveryListRequest;
use App\Http\Requests\Api\DiscoveryReportRequest;
use App\Http\Requests\Api\DiscoverySeenRequest;
use App\Services\Discovery\DiscoveryBoostService;
use App\Services\Discovery\DiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscoveryController extends Controller
{
    public function __construct(
        private readonly DiscoveryService $discovery,
        private readonly DiscoveryBoostService $boost,
    ) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json($this->discovery->getMeta($request->user()));
    }

    public function list(DiscoveryListRequest $request): JsonResponse
    {
        $result = $this->discovery->getListPage(
            $request->user(),
            $request->page(),
            $request->filtersOverride(),
        );

        return response()->json($result);
    }

    public function updateFilters(DiscoveryFiltersUpdateRequest $request): JsonResponse
    {
        return response()->json(
            $this->discovery->updateFilters($request->user(), $request->toDto()),
        );
    }

    public function exhausted(DiscoveryExhaustedRequest $request): JsonResponse
    {
        return response()->json(
            $this->discovery->markExhausted($request->user()),
        );
    }

    public function seen(DiscoverySeenRequest $request): JsonResponse
    {
        return response()->json(
            $this->discovery->recordCardSeen($request->user(), $request->seenUserId()),
        );
    }

    public function report(DiscoveryReportRequest $request): JsonResponse
    {
        $this->discovery->reportUser($request->user(), $request->toDto());

        return response()->json(['message' => 'Report submitted'], 201);
    }

    public function boost(Request $request): JsonResponse
    {
        return response()->json(
            $this->boost->activate($request->user()),
            201,
        );
    }
}
