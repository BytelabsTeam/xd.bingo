<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminSyncBetaUsersRequest;
use App\Services\Admin\AdminBetaUsersService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBetaUsersController extends Controller
{
    public function __construct(
        private readonly AdminBetaUsersService $betaUsers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->betaUsers->list(
            $request->query('q'),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function sync(AdminSyncBetaUsersRequest $request): JsonResponse
    {
        $this->betaUsers->sync($request->validated('user_ids'));

        return response()->json([
            'user_ids' => $this->betaUsers->allBetaUserIds(),
        ]);
    }
}
