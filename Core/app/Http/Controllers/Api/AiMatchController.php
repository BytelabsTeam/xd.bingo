<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AiMatchUnlockRequest;
use App\Models\User;
use App\Services\AiMatch\AiMatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiMatchController extends Controller
{
    public function __construct(
        private readonly AiMatchService $aiMatch,
    ) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json($this->aiMatch->getMeta($request->user()));
    }

    public function list(Request $request): JsonResponse
    {
        return $this->aiMatch->getListResponse($request->user());
    }

    public function profile(Request $request, User $user): JsonResponse
    {
        return response()->json($this->aiMatch->getProfile($request->user(), $user));
    }

    public function unlock(AiMatchUnlockRequest $request): JsonResponse
    {
        $candidate = User::query()->findOrFail($request->candidateUserId());

        return response()->json(
            $this->aiMatch->unlockProfile($request->user(), $candidate)
        );
    }
}
