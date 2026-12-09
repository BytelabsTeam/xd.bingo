<?php

namespace App\Http\Controllers\Api;

use App\DTO\Matching\RandomMatchJoinData;
use App\Enums\MatchPreference;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RandomMatchJoinRequest;
use App\Http\Requests\Api\RandomMatchRevealRequest;
use App\Models\ChatSession;
use App\Services\Matching\RandomMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RandomMatchController extends Controller
{
    public function __construct(
        private readonly RandomMatchService $randomMatchService,
    ) {}

    public function joinQueue(RandomMatchJoinRequest $request): JsonResponse
    {
        $data = new RandomMatchJoinData(
            matchPreference: $request->filled('match_preference')
                ? MatchPreference::from($request->validated('match_preference'))
                : null,
            ageMin: $request->validated('age_min'),
            ageMax: $request->validated('age_max'),
            filterProvinceId: $request->validated('filter_province_id'),
            filterCityId: $request->validated('filter_city_id'),
            desiredTagIds: $request->validated('desired_tag_ids'),
        );

        return response()->json(
            $this->randomMatchService->joinQueue($request->user(), $data)
        );
    }

    public function leaveQueue(Request $request): JsonResponse
    {
        return response()->json($this->randomMatchService->leaveQueue($request->user()));
    }

    public function status(Request $request): JsonResponse
    {
        $result = $this->randomMatchService->status($request->user());

        return response()->json($result instanceof \Illuminate\Http\Resources\Json\JsonResource ? $result : $result);
    }

    public function revealPartnerProfile(RandomMatchRevealRequest $request): JsonResponse
    {
        $session = ChatSession::query()->findOrFail($request->validated('session_id'));

        return response()->json(
            $this->randomMatchService->revealPartnerProfile($request->user(), $session)
        );
    }
}
