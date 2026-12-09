<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LikeSendRequest;
use App\Http\Requests\Api\LikeUnlockRequest;
use App\Models\MemberLike;
use App\Models\User;
use App\Services\Likes\LikeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function __construct(
        private readonly LikeService $likes,
    ) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json($this->likes->meta($request->user()));
    }

    public function received(Request $request): JsonResponse
    {
        return response()->json($this->likes->receivedList($request->user()));
    }

    public function store(LikeSendRequest $request): JsonResponse
    {
        $target = User::query()->findOrFail($request->targetUserId());

        return response()->json(
            $this->likes->like($request->user(), $target),
            201,
        );
    }

    public function unlock(LikeUnlockRequest $request): JsonResponse
    {
        $like = MemberLike::query()->findOrFail($request->likeId());

        return response()->json(
            $this->likes->unlock($request->user(), $like),
        );
    }
}
