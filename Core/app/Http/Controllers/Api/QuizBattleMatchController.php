<?php

namespace App\Http\Controllers\Api;

use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\QuizBattleMatchJoinRequest;
use App\Services\Games\QuizBattle\QuizBattleMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizBattleMatchController extends Controller
{
    public function __construct(
        private readonly QuizBattleMatchService $matchService,
    ) {}

    public function join(QuizBattleMatchJoinRequest $request): JsonResponse
    {
        $status = $this->matchService->joinQueue(
            $request->user(),
            Gender::from($request->validated('opponent_gender')),
        );

        return response()->json($status->resolve());
    }

    public function leave(Request $request): JsonResponse
    {
        $status = $this->matchService->leaveQueue($request->user());

        return response()->json($status->resolve());
    }

    public function status(Request $request): JsonResponse
    {
        $status = $this->matchService->status($request->user());

        return response()->json($status->resolve());
    }
}
