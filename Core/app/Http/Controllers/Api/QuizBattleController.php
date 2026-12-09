<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuizBattleGameAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\QuizBattleGameActionRequest;
use App\Http\Resources\QuizBattleCategoryResource;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\QuizBattleCategory;
use App\Services\Games\QuizBattle\QuizBattleGameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuizBattleController extends Controller
{
    public function __construct(
        private readonly QuizBattleGameService $gameService,
    ) {}

    public function categories(): AnonymousResourceCollection
    {
        $categories = QuizBattleCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return QuizBattleCategoryResource::collection($categories);
    }

    public function sessions(Request $request): JsonResponse
    {
        $games = $this->gameService->listForUser($request->user());

        return response()->json([
            'data' => array_map(
                static fn ($resource) => $resource->resolve(),
                $games,
            ),
        ]);
    }

    public function show(Request $request, ChatGameSession $gameSession): JsonResponse
    {
        abort_unless($gameSession->game_type?->value === 'quiz_battle', 404);

        $game = $this->gameService->getGame($request->user(), $gameSession);

        return response()->json(['data' => $game->resolve()]);
    }

    public function start(Request $request, ChatSession $session): JsonResponse
    {
        $game = $this->gameService->start($request->user(), $session);

        return response()->json(['data' => $game->resolve()]);
    }

    public function action(QuizBattleGameActionRequest $request, ChatSession $session): JsonResponse
    {
        $action = QuizBattleGameAction::from($request->validated('action'));
        $game = $this->gameService->performAction(
            $request->user(),
            $session,
            $action,
            $request->validated(),
        );

        return response()->json(['data' => $game->resolve()]);
    }

    public function actionByGame(QuizBattleGameActionRequest $request, ChatGameSession $gameSession): JsonResponse
    {
        abort_unless($gameSession->game_type?->value === 'quiz_battle', 404);

        $action = QuizBattleGameAction::from($request->validated('action'));
        $game = $this->gameService->performActionOnGame(
            $request->user(),
            $gameSession,
            $action,
            $request->validated(),
        );

        return response()->json(['data' => $game->resolve()]);
    }
}
