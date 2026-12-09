<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminBroadcastMediaUploadRequest;
use App\Http\Requests\Api\Admin\AdminBroadcastPreviewRequest;
use App\Http\Requests\Api\Admin\AdminCreateBroadcastRequest;
use App\Services\Admin\AdminBroadcastService;
use App\Services\Admin\AdminMessageDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBroadcastController extends Controller
{
    public function __construct(
        private readonly AdminBroadcastService $broadcasts,
        private readonly AdminMessageDeliveryService $delivery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 20);

        return $this->broadcasts->list($perPage)->response();
    }

    public function preview(AdminBroadcastPreviewRequest $request): JsonResponse
    {
        $segment = $this->broadcasts->normalizeSegment($request->validated('segment') ?? []);

        return response()->json([
            'recipient_count' => $this->broadcasts->previewCount($segment),
        ]);
    }

    public function store(AdminCreateBroadcastRequest $request): JsonResponse
    {
        return response()->json(
            $this->broadcasts->create($request->validated(), $request->user()),
            201,
        );
    }

    public function uploadMedia(AdminBroadcastMediaUploadRequest $request): JsonResponse
    {
        $stored = $this->delivery->storeMedia(
            $request->file('file'),
            $request->user(),
        );

        return response()->json($stored, 201);
    }
}
