<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AiOnboardingMatchFeedbackRequest;
use App\Http\Requests\Api\AiOnboardingMessageRequest;
use App\Http\Requests\Api\AiOnboardingPhotoRequest;
use App\Http\Resources\UserProfilePhotoResource;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Ai\AiOnboardingService;
use App\Services\Profile\ProfilePhotoService;
use App\Support\LocaleResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiOnboardingController extends Controller
{
    public function __construct(
        private readonly AiOnboardingService $onboarding,
        private readonly ProfilePhotoService $photos,
    ) {}

    public function start(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->start($user, $this->resolveLocale($request)));
    }

    public function restart(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->restart($user, $this->resolveLocale($request)));
    }

    public function fullRestart(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->fullRestart($user, $this->resolveLocale($request)));
    }

    public function sendMessage(AiOnboardingMessageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $ownTagIds = $request->validated('own_tag_ids');
        $ownTagIds = is_array($ownTagIds)
            ? array_values(array_map('intval', $ownTagIds))
            : null;

        $lookingFor = $request->validated('looking_for');
        $lookingFor = is_string($lookingFor) && trim($lookingFor) !== ''
            ? trim($lookingFor)
            : null;

        return response()->json(
            $this->onboarding->sendMessage(
                $user,
                (string) ($request->validated('message') ?? ''),
                $this->resolveLocale($request),
                $ownTagIds,
                $lookingFor,
            ),
        );
    }

    public function status(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->status($user, $this->resolveLocale($request)));
    }

    public function complete(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->tryComplete($user, null, $this->resolveLocale($request)));
    }

    public function matchFeedback(AiOnboardingMatchFeedbackRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->onboarding->submitMatchFeedback(
                $user,
                (int) $request->validated('candidate_id'),
                $request->boolean('liked'),
                trim((string) ($request->validated('reason') ?? '')),
                $this->resolveLocale($request),
            ),
        );
    }

    public function uploadPhoto(AiOnboardingPhotoRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = $this->resolveLocale($request);

        $files = $request->uploadedPhotos();
        $setPrimary = $request->boolean('is_primary', true);

        $result = $this->onboarding->uploadPhotos($user, $files, $setPrimary, $locale);

        return response()->json([
            'photos' => UserProfilePhotoResource::collection(collect($result['photos'])),
            'rejected' => $result['rejected'],
            'status' => $result['status'],
        ]);
    }

    public function deletePhoto(UserProfilePhoto $photo, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->onboarding->assertPhotoAllowedForActiveSession($user);
        $this->photos->delete($user, $photo);

        return response()->json([
            'status' => $this->onboarding->status($user->fresh(['profilePhotos', 'tags', 'ownTags']), $this->resolveLocale($request)),
        ]);
    }

    public function setPrimaryPhoto(UserProfilePhoto $photo, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $locale = $this->resolveLocale($request);

        $result = $this->onboarding->setPrimaryPhoto($user, $photo, $locale);

        return response()->json([
            'photo' => new UserProfilePhotoResource($result['photo']),
            'status' => $result['status'],
        ]);
    }

    public function skipPhoto(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->onboarding->skipPhoto($user, $this->resolveLocale($request)));
    }

    private function resolveLocale(Request $request): string
    {
        return LocaleResolver::fromRequest($request);
    }
}
