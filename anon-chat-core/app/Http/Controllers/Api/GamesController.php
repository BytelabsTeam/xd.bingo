<?php

namespace App\Http\Controllers\Api;

use App\Enums\TruthOrDareGameAction;
use App\Enums\TruthOrDareMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TruthOrDareGameActionRequest;
use App\Http\Requests\Api\TruthOrDareStartRequest;
use App\Http\Resources\GamesCatalogResource;
use App\Http\Resources\TruthOrDareCategoryResource;
use App\Models\ChatSession;
use App\Models\TruthOrDareQuestionCategory;
use App\Http\Resources\ChatGameSessionResource;
use App\Services\Games\QuizBattle\QuizBattleGameService;
use App\Services\Games\TruthOrDare\TruthOrDareGameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GamesController extends Controller
{
    public function __construct(
        private readonly TruthOrDareGameService $gameService,
        private readonly QuizBattleGameService $quizBattleGameService,
    ) {}

    public function catalog(): GamesCatalogResource
    {
        return new GamesCatalogResource(null);
    }

    public function categories(): AnonymousResourceCollection
    {
        $categories = TruthOrDareQuestionCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return TruthOrDareCategoryResource::collection($categories);
    }

    public function activeGame(Request $request, ChatSession $session): JsonResponse
    {
        $game = $this->gameService->activeGame($request->user(), $session)
            ?? $this->quizBattleGameService->activeGame($request->user(), $session);

        return response()->json([
            'data' => $game instanceof ChatGameSessionResource ? $game->resolve() : $game,
        ]);
    }

    public function start(TruthOrDareStartRequest $request, ChatSession $session): JsonResponse
    {
        $mode = TruthOrDareMode::from($request->validated('mode'));
        $game = $this->gameService->start($request->user(), $session, $mode);

        return response()->json(['data' => $game]);
    }

    public function action(TruthOrDareGameActionRequest $request, ChatSession $session): JsonResponse
    {
        $action = TruthOrDareGameAction::from($request->validated('action'));
        $game = $this->gameService->performAction(
            $request->user(),
            $session,
            $action,
            $request->validated(),
        );

        return response()->json(['data' => $game]);
    }

    public function end(Request $request, ChatSession $session): JsonResponse
    {
        $game = $this->gameService->endGame($request->user(), $session);

        return response()->json(['data' => $game]);
    }

    public function aiGenerateQuestion(Request $request, ChatSession $session): JsonResponse
    {
        $game = $this->gameService->aiAskQuestion($request->user(), $session);

        return response()->json(['data' => $game]);
    }
}
