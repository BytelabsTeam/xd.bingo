<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminFaceDetectionConfirmFacesRequest;
use App\Http\Requests\Api\Admin\AdminFaceDetectionMembersRequest;
use App\Http\Requests\Api\Admin\AdminFaceDetectionPurgeRequest;
use App\Http\Requests\Api\Admin\AdminFaceDetectionUserIdsRequest;
use App\Services\Admin\AdminFaceDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminFaceDetectionController extends Controller
{
    public function __construct(
        private readonly AdminFaceDetectionService $faceDetection,
    ) {}

    public function members(AdminFaceDetectionMembersRequest $request): AnonymousResourceCollection
    {
        $data = $request->validated();

        return $this->faceDetection->memberCollection(
            $this->faceDetection->listMembers(
                page: (int) ($data['page'] ?? 1),
                perPage: (int) ($data['per_page'] ?? 20),
            ),
        );
    }

    public function startScan(Request $request): JsonResponse
    {
        /** @var \App\Models\User $admin */
        $admin = $request->user();

        return response()->json($this->faceDetection->startScan($admin));
    }

    public function startAvatarScan(Request $request): JsonResponse
    {
        /** @var \App\Models\User $admin */
        $admin = $request->user();

        return response()->json($this->faceDetection->startAvatarScan($admin));
    }

    public function activeScan(): JsonResponse
    {
        $active = $this->faceDetection->activeScan();

        return response()->json([
            'active' => $active !== null,
            'scan' => $active,
        ]);
    }

    public function scanStatus(string $operationId): JsonResponse
    {
        return response()->json($this->faceDetection->scanStatus($operationId));
    }

    public function confirmFaces(AdminFaceDetectionConfirmFacesRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var list<int> $photoIds */
        $photoIds = array_map('intval', $data['photo_ids']);

        return response()->json($this->faceDetection->confirmFaces($photoIds));
    }

    public function confirmAvatarFaces(AdminFaceDetectionUserIdsRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var list<int> $userIds */
        $userIds = array_map('intval', $data['user_ids']);

        return response()->json($this->faceDetection->confirmAvatarFaces($userIds));
    }

    public function purge(AdminFaceDetectionPurgeRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var list<int> $photoIds */
        $photoIds = array_map('intval', $data['photo_ids']);

        return response()->json($this->faceDetection->purge($photoIds));
    }

    public function purgeAvatars(AdminFaceDetectionUserIdsRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var list<int> $userIds */
        $userIds = array_map('intval', $data['user_ids']);

        return response()->json($this->faceDetection->purgeAvatars($userIds));
    }
}
