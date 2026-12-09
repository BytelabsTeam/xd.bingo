<?php

namespace App\Http\Controllers\Api;

use App\Enums\BlockScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BlockMemberRequest;
use App\Models\User;
use App\Services\Safety\SafetyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SafetyController extends Controller
{
    public function __construct(
        private readonly SafetyService $safety,
    ) {}

    public function block(BlockMemberRequest $request): JsonResponse
    {
        $this->safety->block($request->user(), $request->toDto());

        return response()->json(['message' => 'Blocked'], 201);
    }

    public function unblock(Request $request, User $user): JsonResponse
    {
        $this->safety->unblock($request->user(), $user);

        return response()->json(['message' => 'Unblocked']);
    }

    public function list(Request $request): JsonResponse
    {
        return $this->safety->listBlocks($request->user(), BlockScope::Global)->response();
    }
}
