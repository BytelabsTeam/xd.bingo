<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminGrantAdminRequest;
use App\Models\User;
use App\Services\Admin\AdminAdminsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAdminsController extends Controller
{
    public function __construct(
        private readonly AdminAdminsService $admins,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->admins->list(
            $request->query('q'),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function store(AdminGrantAdminRequest $request): JsonResponse
    {
        return response()->json(
            $this->admins->grant((int) $request->validated('user_id')),
            201,
        );
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $this->admins->revoke($user, $actor);

        return response()->json([
            'self_revoked' => $result['self_revoked'],
            'admin' => $result['admin'],
        ]);
    }
}
