<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAnalyticsService;
use App\Services\Admin\AdminMemberAnalyticsService;
use App\Services\Admin\AdminMemberLeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analytics,
        private readonly AdminMemberAnalyticsService $memberAnalytics,
        private readonly AdminMemberLeaderboardService $leaderboard,
    ) {}

    public function overview(): JsonResponse
    {
        return response()->json($this->analytics->overview());
    }

    public function members(): JsonResponse
    {
        return response()->json($this->memberAnalytics->snapshot());
    }

    public function refreshMembers(): JsonResponse
    {
        return response()->json($this->memberAnalytics->refresh());
    }

    public function memberLeaderboard(Request $request): JsonResponse
    {
        $request->validate([
            'range' => ['nullable', Rule::in(AdminMemberLeaderboardService::RANGES)],
        ]);

        return response()->json(
            $this->leaderboard->leaderboard((string) $request->input('range', 'last_7d')),
        );
    }

    public function refreshMemberLeaderboard(Request $request): JsonResponse
    {
        $request->validate([
            'range' => ['nullable', Rule::in(AdminMemberLeaderboardService::RANGES)],
        ]);

        return response()->json(
            $this->leaderboard->refresh((string) $request->input('range', 'last_7d')),
        );
    }
}
