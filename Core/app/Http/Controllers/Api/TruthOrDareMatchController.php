<?php

namespace App\Http\Controllers\Api;

use App\Enums\TruthOrDareMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TruthOrDareMatchJoinRequest;
use App\Services\Games\TruthOrDare\TruthOrDareMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TruthOrDareMatchController extends Controller
{
    public function __construct(
        private readonly TruthOrDareMatchService $matchService,
    ) {}

    public function join(TruthOrDareMatchJoinRequest $request): JsonResponse
    {
        $status = $this->matchService->joinQueue(
            $request->user(),
            TruthOrDareMode::from($request->validated('mode')),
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
