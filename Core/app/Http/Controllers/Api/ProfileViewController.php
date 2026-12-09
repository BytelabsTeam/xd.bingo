<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProfileViewRecordRequest;
use App\Http\Requests\Api\ProfileViewUnlockRequest;
use App\Models\MemberProfileView;
use App\Models\User;
use App\Services\ProfileViews\ProfileViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileViewController extends Controller
{
    public function __construct(
        private readonly ProfileViewService $profileViews,
    ) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json($this->profileViews->meta($request->user()));
    }

    public function received(Request $request): JsonResponse
    {
        return response()->json($this->profileViews->receivedList($request->user()));
    }

    public function store(ProfileViewRecordRequest $request): JsonResponse
    {
        $target = User::query()->findOrFail($request->targetUserId());

        return response()->json(
            $this->profileViews->record($request->user(), $target),
            201,
        );
    }

    public function unlock(ProfileViewUnlockRequest $request): JsonResponse
    {
        $view = MemberProfileView::query()->findOrFail($request->profileViewId());

        return response()->json(
            $this->profileViews->unlock($request->user(), $view),
        );
    }
}
