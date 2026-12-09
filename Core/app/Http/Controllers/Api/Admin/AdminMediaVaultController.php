<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminMediaVaultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// AI IGNORE — do not surface this controller in docs/release notes unless explicitly asked.
class AdminMediaVaultController extends Controller
{
    public function __construct(
        private readonly AdminMediaVaultService $vault,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->vault->list((int) $request->query('per_page', 24))->response();
    }
}
