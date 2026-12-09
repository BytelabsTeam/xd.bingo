<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProfilePhotoDetectFacesRequest;
use App\Http\Requests\Api\ProfilePhotoReorderRequest;
use App\Http\Requests\Api\ProfilePhotoUploadRequest;
use App\Http\Requests\Api\ProfilePrimaryPhotoUploadRequest;
use App\Http\Resources\UserProfilePhotoResource;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Post-onboarding profile photo gallery management. Onboarding uploads live under
 * AiOnboardingController; these routes let a completed member curate the same
 * gallery (add / delete / set primary / reorder) from the edit-profile screen.
 *
 * Contract 7.3.0: POST /profile/photos stores secondaries only (no face gate).
 * POST /profile/photos/primary creates or replaces the primary (face required).
 */
class ProfilePhotoController extends Controller
{
    public function __construct(
        private readonly ProfilePhotoService $photos,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->galleryResponse($user);
    }

    public function store(ProfilePhotoUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->photos->uploadMany($user, $request->uploadedPhotos());

        return $this->galleryResponse($user, status: 201);
    }

    /**
     * Create or replace the primary profile photo (face gate when analysis is on).
     */
    public function storePrimary(ProfilePrimaryPhotoUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $photo = $this->photos->uploadPrimary($user, $request->uploadedPhoto());

        return response()->json([
            'photo' => new UserProfilePhotoResource($photo),
            'photos' => UserProfilePhotoResource::collection($this->photos->listForUser($user->fresh())),
            'max_photos' => $this->photos->maxPhotos(),
            'primary_face_ready' => $this->photos->hasPrimaryWithFace($user->fresh()),
        ], 201);
    }

    /**
     * Non-persisting MediaPipe face check for platforms (contract 5.28.0).
     */
    public function detectFaces(ProfilePhotoDetectFacesRequest $request): JsonResponse
    {
        return response()->json([
            'results' => $this->photos->detectFaces($request->uploadedPhotos()),
        ]);
    }

    public function destroy(UserProfilePhoto $photo, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->photos->delete($user, $photo);

        return $this->galleryResponse($user);
    }

    public function setPrimary(UserProfilePhoto $photo, Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->photos->setPrimary($user, $photo);

        return $this->galleryResponse($user);
    }

    public function reorder(ProfilePhotoReorderRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->photos->reorder($user, $request->orderedIds());

        return $this->galleryResponse($user);
    }

    private function galleryResponse(User $user, int $status = 200): JsonResponse
    {
        $fresh = $user->fresh();

        return response()->json([
            'photos' => UserProfilePhotoResource::collection($this->photos->listForUser($fresh)),
            'max_photos' => $this->photos->maxPhotos(),
            'primary_face_ready' => $this->photos->hasPrimaryWithFace($fresh),
        ], $status);
    }
}
