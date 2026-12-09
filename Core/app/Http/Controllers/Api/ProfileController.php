<?php

namespace App\Http\Controllers\Api;

use App\Enums\PublicProfileContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProfileAvatarRequest;
use App\Http\Requests\Api\ProfileDesiredTagsUpdateRequest;
use App\Http\Requests\Api\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Profile\ProfileService;
use App\Services\Profile\PublicProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
        private readonly PublicProfileService $publicProfileService,
    ) {}

    public function get(Request $request): JsonResponse
    {
        $result = $this->profileService->get($request->user());

        return response()->json($result instanceof \Illuminate\Http\Resources\Json\JsonResource ? $result : $result);
    }

    public function update(ProfileUpdateRequest $request): JsonResponse
    {
        return response()->json(
            $this->profileService->update($request->user(), $request->toDto())
        );
    }

    public function getDesiredTags(Request $request): JsonResponse
    {
        return response()->json(
            $this->profileService->getDesiredTags($request->user())
        );
    }

    public function moreInfoOptions(): JsonResponse
    {
        return response()->json(
            $this->profileService->moreInfoOptions()
        );
    }

    public function updateDesiredTags(ProfileDesiredTagsUpdateRequest $request): JsonResponse
    {
        return response()->json(
            $this->profileService->updateDesiredTags(
                $request->user(),
                $request->desiredOwnTagIds(),
            )
        );
    }

    public function getPublic(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();

        $result = $this->publicProfileService->get($viewer, $user, PublicProfileContext::Discovery);

        return response()->json($result instanceof \Illuminate\Http\Resources\Json\JsonResource ? $result : $result);
    }

    public function uploadAvatar(ProfileAvatarRequest $request): JsonResponse
    {
        return response()->json(
            $this->profileService->uploadAvatar($request->user(), $request->file('avatar'))
        );
    }

    public function completeOnboarding(Request $request): JsonResponse
    {
        return response()->json($this->profileService->completeOnboarding($request->user()));
    }
}
